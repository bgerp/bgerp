import {basicSetup, minimalSetup} from "codemirror"
import {Compartment, EditorState, StateEffect, StateField} from "@codemirror/state"
import {EditorView, highlightActiveLine, highlightActiveLineGutter, keymap, lineNumbers} from "@codemirror/view"
import {oneDark} from "@codemirror/theme-one-dark"
import {StreamLanguage, LRLanguage, LanguageSupport, syntaxTree} from "@codemirror/language"
import {autocompletion, snippetCompletion, completeFromList} from "@codemirror/autocomplete"
import {searchKeymap} from "@codemirror/search"
import {indentWithTab, invertedEffects} from "@codemirror/commands"
import {css} from "@codemirror/lang-css"
import {html} from "@codemirror/lang-html"
import {javascript} from "@codemirror/lang-javascript"
import {json} from "@codemirror/lang-json"
import {markdown} from "@codemirror/lang-markdown"
import {php} from "@codemirror/lang-php"
import {sql} from "@codemirror/lang-sql"
import {xml} from "@codemirror/lang-xml"
import {yaml} from "@codemirror/lang-yaml"
import {properties} from "@codemirror/legacy-modes/mode/properties"

const languages = new Map(Object.entries({
    css, html, js: javascript, json, md: markdown, php, sql, xml, yaml,
    ts: () => javascript({typescript: true}),
    ini: () => StreamLanguage.define(properties)
}))

// Extensions must share the editor's exact instances of the CodeMirror modules.
export function registerLanguage(name, factory) {
    languages.set(name, () => factory({
        EditorView, EditorState, StreamLanguage, LRLanguage, LanguageSupport, syntaxTree,
        autocompletion, snippetCompletion, completeFromList
    }))
}

const bg = {
    "Find": "Търсене", "Replace": "Замяна", "next": "следващо", "previous": "предишно",
    "all": "всички", "match case": "регистър", "regexp": "рег. израз", "by word": "цяла дума",
    "replace": "замени", "replace all": "замени всички", "close": "затвори",
    "Go to line": "Към ред", "go": "отиди", "Fold line": "Свий реда", "Unfold line": "Разгъни реда"
}

function access(readOnly) {
    return [EditorState.readOnly.of(readOnly), EditorView.editable.of(!readOnly),
        EditorView.contentAttributes.of(readOnly ? {tabindex: "0", "aria-readonly": "true"} : {})]
}

// CodeMirror normalizes all line breaks. For mixed files keep one marker per break
// alongside the document, including its undo history. NUL denotes a CRLF pair.
function mixedEndings(text, defaultEol, extensions) {
    const marker = defaultEol === "\r\n" ? "\0" : defaultEol
    const restore = StateEffect.define()
    const endings = StateField.define({
        create: () => text.replace(/\r\n/g, "\0").replace(/[^\r\n\0]/g, ""),
        update(previous, tr) {
            for (let i = tr.effects.length - 1; i >= 0; i--) {
                if (tr.effects[i].is(restore)) return tr.effects[i].value
            }
            if (!tr.docChanged) return previous
            let result = "", start = 0
            const doc = tr.startState.doc
            tr.changes.iterChanges((from, to, newFrom, newTo, inserted) => {
                const first = doc.lineAt(from).number - 1
                const after = doc.lineAt(to).number - 1
                const added = inserted.lines - 1
                if (after - first === added) return
                result += previous.slice(start, Math.min(after, first + added))
                if (added > after - first) result += marker.repeat(added - (after - first))
                start = after
            })
            return result + previous.slice(start)
        }
    })
    extensions.push(endings, invertedEffects.of(tr =>
        tr.docChanged ? [restore.of(tr.startState.field(endings))] : []))
    return state => {
        const breaks = state.field(endings)
        let index = 0
        return state.doc.toString().replace(/\n/g, () => {
            const value = breaks[index++]
            return value === "\0" ? "\r\n" : value
        })
    }
}

export function create(parent, options = {}) {
    const mode = new Compartment()
    const theme = new Compartment()
    const language = languages.get(options.language)
    const prose = !language || options.language === "md"
    const extensions = [
        mode.of(access(!!options.readOnly)),
        theme.of(options.dark ? oneDark : []),
        EditorView.contentAttributes.of({"aria-label": options.label || "CodeMirror"}),
        EditorView.theme({
            "&": {height: "100%"},
            ".cm-scroller": {overflow: "auto"},
            ".cm-content": {padding: "8px 0"}
        })
    ]
    if (options.locale === "bg") extensions.push(EditorState.phrases.of(bg))
    if (options.onSave) {
        extensions.push(keymap.of([{key: "Mod-s", run: () => { options.onSave(); return true }}]))
    }
    if (options.onChange) {
        extensions.push(EditorView.updateListener.of(update => {
            if (update.docChanged) options.onChange(update.state.doc)
        }))
    }
    if (language) {
        extensions.push(basicSetup, language(), keymap.of([indentWithTab]))
    } else {
        extensions.push(minimalSetup, keymap.of(searchKeymap))
        if (options.lineNumbers) extensions.push(lineNumbers(), highlightActiveLineGutter(), highlightActiveLine())
    }
    if (prose || options.wrap) extensions.push(EditorView.lineWrapping)
    const serialize = options.mixedEol ? mixedEndings(options.text, options.mixedEol, extensions) : null
    const view = new EditorView({parent, doc: options.text || "", extensions})
    return {
        view,
        getText: () => serialize ? serialize(view.state) : view.state.doc.toString(),
        setReadOnly: value => view.dispatch({effects: mode.reconfigure(access(value))}),
        setDark: value => view.dispatch({effects: theme.reconfigure(value ? oneDark : [])})
    }
}

// Keep the original textarea as the form control and as a fallback without JS.
export function attach(id, options) {
    const target = document.getElementById(id)
    const field = target?.matches("textarea") ? target : target?.querySelector("textarea")
    if (!field || field.hidden || field.disabled || field.readOnly) return
    const parent = document.createElement("div")
    parent.className = "bgerp-code-field"
    parent.style.height = (field.rows * 1.5 + 1) + "em"
    parent.style.border = "1px solid #b1b8c2"
    field.after(parent)
    const editor = create(parent, {
        ...options,
        text: field.value,
        label: field.labels?.[0]?.textContent || field.name,
        onChange: doc => {
            field.value = doc.toString()
            field.dispatchEvent(new Event("input", {bubbles: true}))
        }
    })
    field.hidden = true
    field.style.display = "none"
    field.addEventListener("focus", () => editor.view.focus())
    editor.view.contentDOM.addEventListener("blur", () => field.dispatchEvent(new Event("change", {bubbles: true})))
    field.form?.addEventListener("reset", () => setTimeout(() => {
        editor.view.dispatch({changes: {from: 0, to: editor.view.state.doc.length, insert: field.value}})
    }))
}
