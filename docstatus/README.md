# Document statuses

`docstatus_Notes` keeps short status rows for documents: a message, a warning or an error left
by a person, a process or an AI agent. A row has the document (`containerId`), a `severity`
(`message`, `warning`, `error`), a richtext `text` (bbCode and `#handles` allowed, up to 1000
characters), a `state` (`active`, `closed` or `rejected` - closed rows are resolved or outdated:
hidden under the document, kept in the history; rejected rows remain crossed out),
`sharedUsers` (empty = everyone who can see the
document; otherwise the listed users, the author and `ceo`/`admin`) and a source
(`sourceClass`/`sourceId`: the process, conversation or tool that left it).

API: `docstatus_Notes::add($containerId, $severity, $text, ['sharedUsers' => ..., 'sourceClass'
=> ..., 'sourceId' => ...])`, `close($id)`, `getFor($containerId, $userId, $onlyActive)`,
`countActive($containerId, $userId)` (count and top severity), `canSee($rec, $userId)`,
`getVisibilityCondition($userId)`. Adding and closing invalidate the document cache
(`doc_DocumentCache::cacheInvalidation`), where the rows are rendered per user.

`docstatus_plg_Document` is installed on `core_Master` as a family plugin and acts only on
managers with `doc_DocumentPlg`, only on screen (never in print, PDF, XHTML/email, plain text or
LLM exports). It puts the rows under the document handle (`ABOVE_LETTER_HEAD`, the last
`MAX_ROWS` with a link to the rest) and a "Статус" button in the hidden (▽) part of the toolbar
for users with the `add` right (a `powerUser` who can see the document); there is no counter in
the handle line - the rows themselves are the signal. The author or `ceo`/`admin` may close an
active row (`act_Close`, also from the list). Rows are never edited: close and add a new one.

The withdrawal icon (`act_Reject`, also in the list row tools) requires confirmation and is
available only to the author with current document access. Aida statuses use the execution
user as their author, so the same rule covers statuses left in that user's session. Sharing
a status or having an administrator role does not grant withdrawal of another user's status.
The original text, author and source are preserved; `modifiedBy`/`modifiedOn` record who
withdrew it and when, alongside an audit log. Withdrawn rows are excluded from the active
API and severity counts. The document also shows a link to visible withdrawn statuses,
even when they fall outside the last `MAX_ROWS`. The list offers a `rejected` state filter.
Run the `docstatus` package setup after deployment to extend the existing state enum.

Other packages contribute dynamic rows without storing copies: install a plugin on
`docstatus_Notes` and implement `on_AfterPrepareRows($mvc, &$rows, $containerId, $userId)`,
adding objects with `severity` (`message`, `warning`, `error` or `chat` - the dark blue style,
where links, nicks and times get fixed light colours instead of their role and time colours),
`text`, `author`, `time`, `source` (HTML), `closeUrl` and optional `rejectUrl` (URL arrays or null) and `createdOn` (for
the order). A source class may implement `getDocStatusSource($sourceId, $rec)` to describe
itself in the row; otherwise a readable master record is linked or the class title is shown.

The list (`Система » Статуси на документи`, `ceo`/`admin`) is the overview of all documents
with statuses; `?containerId=` opens the statuses of one document for anyone who can see it,
restricted to the rows visible to that user.

Regression test: `php -n docstatus/tests/notes.php`. Initialize the package after deployment:
it creates the table and installs the document plugin.
