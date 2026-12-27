import {build} from "esbuild"
import {readFileSync, writeFileSync} from "node:fs"

const {metafile} = await build({
    entryPoints: ["src/editor.js"],
    outfile: "js/editor.min.js",
    format: "iife",
    globalName: "bgCodeMirror",
    bundle: true,
    minify: true,
    target: "es2018",
    metafile: true,
    banner: {js: "/*! CodeMirror 6 for bgERP. See codemirror/LICENSE. */"}
})

// Ship the notices of the libraries actually included in the browser bundle.
const packages = new Set()
for (const path of Object.keys(metafile.inputs)) {
    const match = path.match(/^node_modules\/((?:@[^/]+\/)?[^/]+)\//)
    if (match) packages.add(match[1])
}
const notices = [...packages].sort().map(name => {
    const base = "node_modules/" + name + "/"
    const {version} = JSON.parse(readFileSync(base + "package.json"))
    const license = readFileSync(base + "LICENSE", "utf8").trim().replace(/[ \t]+$/gm, "")
    return name + " " + version + "\n\n" + license
})
writeFileSync("LICENSE", notices.join("\n\n---\n\n") + "\n")
