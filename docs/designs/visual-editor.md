# Visual template editor (design record, 2026-12-14)

Status: design accepted by the owner on 2026-12-14; nothing implemented. Branch: `MOODLE_503_STABLE`.

## 1. Origin and the owner's decisions

The owner asked for a template editor with the visual building experience of
`EduardoKrausME/moodle-mod_certificatebeautiful` (read at `514e9a7`, 2026-12-10), without its code
pattern. The study that preceded this record compared three paths: port GrapesJS and mPDF, put
GrapesJS over the current elements, or write an editor of our own over tool_certificate's data
model. The third was recommended and accepted.

Decisions of 2026-12-14:

| # | Question | Decision |
|---|---|---|
| D1 | Client technology | React in `js/esm/src`, Moodle 5.3+ only: the fleet's standard. |
| D2 | Precision of positions | Decimal millimetres (two places), replacing integer millimetres. |
| D3 | Starter models (a gallery of ready designs) | Leave room for them; build them in the last stage, not now. |
| D4 | Architecture | Keep the element model: positions in mm, each element type draws itself in TCPDF through its `render()`, element types stay subplugins. No GrapesJS, no mPDF, no HTML document per page. |

## 2. What we take from certificatebeautiful, and what we do not

Taken, as experience only:

- A canvas at a real scale with zoom, where elements are moved and resized directly.
- A palette of blocks dragged onto the page, including one block per data field ("Full name",
  "Email", "Course name") instead of one generic "user field" element to configure.
- A properties panel beside the canvas (font, size, colour, alignment, position, size) instead of
  a modal per change.
- Layers, undo and redo, duplicate, guides that snap to the page centre, margins and other
  elements.
- A live PDF preview beside the editor.
- Fonts that look the same on the canvas and in the PDF.
- Starter models (stage 7, D3).

Not taken:

- GrapesJS 0.21.8 and mPDF (94 MB vendored). Their model is one HTML document per page; ours is a
  list of elements drawn by subplugins, which `mod_coursecertificate`, the fork's extra elements
  (`enrolapply`, `enrolstart`, `muprog`, `mucertify`, `legalname`, `program`) and every existing
  template depend on. mPDF also refuses nested positioning: certificatebeautiful forces
  `position: initial !important` on every descendant to work around it.
- Any asset. Its model backgrounds are under the Freepik free licence and several of its signature
  fonts are "personal use" or "demo" licences: none can ship in a GPL plugin.
- Its code shape: an editor page outside Moodle's output, lang strings of seven languages in a PHP
  array, HTML and CSS stored as `PARAM_RAW` and given to the PDF engine whole, images stored as
  base64 inside a JSON text column, field values substituted into HTML unescaped.

## 3. Facts this design stands on

Read on `MOODLE_503_STABLE` at `6aeb42d` (upstream 5.0.13 merged).

The editor today:

- `amd/src/template-edit.js` (248 lines, jQuery UI): elements are moved, never resized; every
  add, edit and page change opens a `core_form/modalform` and ends in `window.location.reload()`.
- The scale is a constant: `mmToPx()` multiplies by 2, marked in the code as still to be replaced by a ratio (`template-edit.js`). An A4
  landscape page is 594 px wide on screen.
- A drag ends in `tool_certificate_update_element` with integer `posx` and `posy`
  (`classes/external/elements.php:72-113`); positions are rounded to the millimetre.
- The canvas body of an element is its `render_html()`, styled by
  `element_helper::render_html_content()` (`classes/element_helper.php:101-117`), whose CSS
  `font-family` is the TCPDF font name (`freesans`, `dejavusans`...). No browser has those names,
  so the canvas shows a fallback font and the text wraps differently from the PDF.

The data model:

- `tool_certificate_elements`: `posx`, `posy`, `width` and `refpoint` are `int(10)`, nullable; the
  persistent declares them `PARAM_INT` (`classes/persistent/element.php:77-96`). There is no height
  column: the image element keeps its width and height in the `data` JSON, and the paragraph
  element design (`certificate-paragraph-element-design`, branch `feature/paragraph-element`) does
  the same.
- `refpoint` decides what `posx` means: 0 the left edge, 1 the centre, 2 the right edge
  (`element_helper::render_content()`, `classes/element_helper.php:59-92`).
- `tool_certificate_pages`: `width`, `height`, `leftmargin`, `rightmargin` in integer mm. They stay
  integers (page sizes are standard sizes).
- Readers that assume integers: `certificateelement_code\element::get_width(): int`
  (`element/code/classes/element.php:226`), the position fields of the element form
  (`element_helper.php:162-206`, `PARAM_INT` and `clean_param(..., PARAM_INT)`), the web service,
  the persistent, `tests/behat/show_position_x_y.feature`. The extra element repositories
  (`moodle-certificateelement_*`) are swept in stage 1 for the same.

Access today:

- Every editing door asks `template::require_can_manage()`, which is
  `has_capability('tool/certificate:manage', <template's context>)` (`classes/permission.php:41-55`).
  Templates live in the system or a category context (`tool_certificate_templates.contextid`).
- `tool/certificate:manage` declares no `riskbitmask` (`db/access.php`) and is given to the
  `manager` and `editingteacher` archetypes. Text elements go through
  `element_helper::format_text()`, which calls `format_text(..., FORMAT_HTML)` without `trusted` or
  `noclean` (`element_helper.php:750-753`): their HTML is cleaned.
- Element files: areas `element` and `elementaux`, item id = element id, served by
  `tool_certificate_pluginfile()` after `require_can_manage()` (`lib.php:63-75`).
- Issued certificates keep their PDF as a stored file made at issue time; editing a template
  changes an issued PDF only when its file is regenerated or missing
  (`template::create_issue_file()`, `get_issue_file()`).

Pre-existing gaps this work closes (found while reading, not yet confirmed by a test):

- **G1.** Adding an element through `edit_element_form` checks only that the class exists
  (`element::instance()`, `classes/element.php:59-85`); the menu that offers types checks that the
  subplugin is enabled and that `can_add()` holds (`element_helper::get_available_element_types()`,
  `element_helper.php:453-474`). A crafted form post adds a disabled type. The rule lives in the
  menu only.
- **G2.** `render_html_content()` writes the stored colour into a `style` attribute unchecked
  (`element_helper.php:110`); `colour` is `PARAM_NOTAGS`. `html_writer` escapes the attribute, so
  there is no breakout, but a value such as `red;position:fixed;inset:0` paints over the editing
  page (fleet rule: colours sanitised before a `style=` attribute).
- **G3.** `tool_certificate_update_element` writes positions and order without an event (fleet
  rule: an event on every write of a web service).

Upstream churn: six upstream commits since 2023 touched `template-edit.js` and the `edit_layout*`
templates, out of 318 on `MOODLE_500_STABLE`. Replacing them costs little at sync time.

## 4. Scope and branches

- `MOODLE_503_STABLE` only. Its `$plugin->supported` becomes `[503, 503]`, `ci.yml` loses the 5.0
  to 5.2 jobs, and the README says so (stage 1). `MOODLE_500_STABLE` keeps the old editor and the
  integer columns.
- The new editor replaces the old one in the release that ships it: `template-edit.js`,
  `edit_layout*.mustache` and `amd/build/template-edit.min.js*` are removed then, not kept as dead
  code. Stages E2-E4 are pull requests into a long-lived branch `feature/visual-editor`, which
  merges into `MOODLE_503_STABLE` once E4 passes its gates, so the stable branch never carries
  half an editor. E1 merges into `MOODLE_503_STABLE` directly; E5-E7 too, after the editor is
  there.
- UI components: tool_certificate is outside the fleet Design System's set, so markup and
  behaviour come from core's UI Component Library and the Design System Storybook pinned to core
  5.3 (fleet rule). `@moodlehq/design-system` is imported from `js/esm/src`, never vendored.
- React setup follows `block_compass`'s ADR-006 (`docs/adr/006-react-client.md` there) and its
  lessons: a component imports no AMD module (bridge through `window.require` in one `amd.ts`),
  `data-react-props` is the props object itself, strings and pix icons arrive as props, a rebuilt
  `js/esm` module needs `mdl purge`, `tsc --noEmit` is a gate.

## 5. Architecture

### 5.1 Page and payload

`template.php` keeps its route, capability checks and header. The edit region becomes one
Mustache shell with the `react` helper, mounting `Editor` with a payload built per request by a
new exporter, `output/editor_payload`, from an allowlist (section 9, answer 9):

- template: id, name, context id, `previewurl`;
- pages: id, sequence, width, height, left and right margins;
- elements: id, page id, type, name, sequence, geometry (`posx`, `posy`, `width`, `height` or
  null), properties (`font`, `fontsize`, `colour`, `refpoint`), `html` (the element's
  `render_html()`), `capabilities` (5.3);
- palette: the addable types and their presets (5.4);
- fonts: the font list of the element form (key and display name), the sizes list;
- strings and icons the components use.

The element's `data` JSON never goes to the client: it can hold configuration the client has no
use for.

### 5.2 Client modules (`js/esm/src`)

`Editor.tsx` (state, save queue, keyboard), `Canvas.tsx` (pages, zoom, rulers, guides),
`ElementBox.tsx` (one element: selection, move and resize handles), `Palette.tsx`,
`Inspector.tsx` (properties form), `Layers.tsx` (order per page), `Toolbar.tsx`,
`PdfPreview.tsx`, `geometry.ts` (mm and px, `refpoint` offsets, snapping), `history.ts`
(stage 5), `repository.ts` (web service calls through the bridge), `amd.ts`, `str.ts`,
`types.ts`.

Geometry: the page is drawn at `scale` px per mm, where `scale` fits the page to the canvas width
and zoom multiplies it. The client works in mm with two decimals and converts at the edge. `posx`
keeps its meaning per `refpoint`: the box's left edge on screen is `posx - width * refpoint / 2`,
as today. Moving by keyboard: arrows 1 mm, Shift+arrows 10 mm, Alt+arrows 0.1 mm. Snapping: page
centre lines, the margins, the edges and centres of the other elements of the page, within 2 mm
at 100 % zoom; holding Shift while dragging disables it, as today.

### 5.3 What each element type declares

The base `element` class gains three methods with defaults, so an element subplugin that does
nothing keeps working with moving, width and the common properties:

- `editor_capabilities(): array` with `resize` (`none`, `width` or `both`), `keepratio`, and the
  common properties the inspector may edit for it (a subset of `font`, `fontsize`, `colour`,
  `refpoint`). Default: `resize = width`, all four properties.
- `get_geometry(): array` and `apply_geometry(array $geometry): void` over `posx`, `posy`,
  `width`, `height`. Default: the columns, `height` null. The image, user picture, digital
  signature, code and border elements override them where their sizes live in `data` (to be
  listed per element in stage 2 from their code), and the paragraph element when it lands.
- `editor_presets(): array` (5.4). Default: none.

Type-specific settings (an image's file, a user field's field, a date's format) stay in the
element's existing form, opened from the inspector's "More settings" through `core_form/modalform`
via the bridge. Its submission refreshes that element's payload; the page is not reloaded.

### 5.4 Adding from the palette

The palette lists the addable types (G1's rule, 9.4). A type adds in one of two ways:

- **Quick add.** The element declares presets in `editor_presets()`: a key, a label, an icon and
  the `data` the server writes for it (a closed map in PHP, never posted). Examples: the user field
  element offers one preset per user field ("Full name", "Email"...), the date element one per
  date type, the code element one. A drop calls `tool_certificate_create_element` with the page,
  the type, the preset key and the drop position.
- **Configured add.** A type with no preset opens its existing form with the drop position in the
  form's arguments, as the current "Add element" does with a suggested position.

Variables of the paragraph element (`{{user:fullname}}`...) will be offered in the inspector of a
paragraph, from the same `collect_variables` hook, when that element lands.

### 5.5 Saving

Every change is applied on screen at once and queued. One request at a time leaves the queue:
`tool_certificate_save_layout` with the template id and a list of changes, each `{id, posx, posy,
width, height, font, fontsize, colour, refpoint}` with only the fields that changed. The server
answers with the changed elements' payload (geometry, properties, `html`), which replaces the
client's copy. A failure shows `core/notification`'s exception, discards the queue and reloads the
payload from `tool_certificate_get_layout`. Order changes keep using
`tool_certificate_update_element` with `sequence`.

Two editors of one template: the last write wins, as today. A `timemodified` check per element
was considered and left out: two managers editing one template's layout at once has not been
reported, and the cost is a conflict interface.

Deleting an element keeps today's confirmation and web service, and is not undoable (an undo
would have to restore its files).

### 5.6 Fidelity

- **Fonts.** The plugin ships web fonts (`woff2`, in a `fonts/` directory, served as static
  files) for the TCPDF families the font list offers: FreeSans, FreeSerif, FreeMono (GPL with the
  font exception, as in core), DejaVu Sans, Serif and Mono, and Liberation Sans, Serif and Mono as
  metric-compatible stand-ins for TCPDF's core Helvetica, Times and Courier. `@font-face` rules map
  each TCPDF key (`freesans`, `freesansb`...) to its face, scoped to the editor's root class. The
  CJK families keep a browser fallback, named in the inspector. Licences go to
  `thirdpartylibs.xml`.
- **Element bodies.** Stage 4 reviews `render_html()` of every element in `element/` and in the
  `moodle-certificateelement_*` repositories against its PDF: width, wrapping, line height,
  `refpoint`, image ratio.
- **PDF preview.** A side panel loads the existing preview (`view.php?templateid=&preview=1&code=previewing`,
  as the templates report links it) in an `iframe`, refreshed 1.5 s after the queue empties and by
  a button. It is the truth when the canvas and the PDF differ in line breaking, and the editor
  says so in the panel's title.

### 5.7 Room for starter models (D3)

Nothing of the models is built before stage 7, but two choices keep the room:

- The list of changes `save_layout` takes is the shape a model's element entries will use
  (type, geometry, properties, plus a preset key or the element form's data), so stage 7 adds a
  format around it instead of a second vocabulary.
- An empty template opens on an empty state with "Add your first element" and a reserved place for
  "Start from a model", which stage 7 fills. No string or control for models ships before then.

## 6. Data changes (stage 1)

- `posx`, `posy`, `width` of `tool_certificate_elements` become `NUMBER(10, 2)`, nullable, in
  `install.xml` and in one upgrade step (`change_field_type` per field, existing integers kept).
  The step's number follows this branch's version series (`2026120801` today, `$plugin->release`
  `5.0.13+uai.1`) and stays below `$plugin->version`; `MOODLE_500_STABLE` keeps integers, so
  `install.xml` differs between branches on these three fields only, and its `VERSION` attribute
  stays identical.
- The persistent declares them `PARAM_FLOAT`; every getter returns `?float` (the database returns
  strings); `certificateelement_code\element::get_width()` and any extra element typed `int` change
  in the same release.
- The element form's position and width fields become the core `float` element, which reads the
  user's decimal separator (pt_br writes `12,5`) through `unformat_float()`.
- Values are rounded to two decimals on save, and bounded: `posx` and `posy` within
  `[-pagewidth, 2 * pagewidth]` and `[-pageheight, 2 * pageheight]`, `width` and `height` within
  `[0, 2 * pagewidth]` and `[0, 2 * pageheight]`. One function holds the bounds (9.4).
- `fontsize` stays an integer in points.
- `show_position_x_y.feature` and the position tests are updated to decimals.

## 7. Stages

Each stage is one pull request, gated by its tier (fleet section 4), into the branch section 4
names.

Estimates are developer days and include each stage's gate, Behat and browser pass.

| Stage | Content | Tier | Estimate |
|---|---|---|---|
| E0 | This record | 0 | done |
| E1 | Decimal columns (section 6), `supported [503, 503]` and `ci.yml`, sweep of integer readers here and in the extra element repositories, G3's event for `update_element` | 3 | 2-3 days |
| E2 | React shell and payload, canvas with zoom and rulers, select, move, resize, keyboard, snapping, inspector for the common properties, layers, "More settings", `save_layout` and `get_layout`, the element methods of 5.3, G2 (colour validated on save and before the style attribute) | 3 | 12-16 days |
| E3 | Palette: `create_element` with presets, configured add at the drop point, `duplicate_element`; G1's rule shared by the form door | 3 | 2-3 days |
| E4 | Fidelity: web fonts, `render_html()` review per element, PDF preview panel | 2 | 5-7 days |
| E5 | Undo and redo (inverse batches through `save_layout`), multi-select, copy and paste, align and distribute | 2 | 3-4 days |
| E6 | Fonts uploaded by the administrator (section 8) | 3 | 4-6 days |
| E7 | Starter models: model format and import, export of a template to that format, the gallery in the empty state, the models' art (D3: last, not scheduled) | 3 | 3-4 days, art apart |

E1-E4 are the study's MVP (20-27 days) plus D2's decimals: 21-29 days. With E5, 24-33; with every
stage, 31-43, the art of the models not counted. E6 is optional: the owner has not decided on it.

Behat: drags are flaky under Selenium, so the scenarios use the keyboard and the inspector (move
by arrows, type a position, resize by the inspector) and one smoke drag. Each stage adds a browser
pass on m503 with screenshots, and a pass in the Moodle App is not needed (the editor is not in
the app).

## 8. Fonts uploaded by the administrator (stage 6, optional)

- Upload of TTF or OTF files by holders of `moodle/site:config` on a new admin page; the file is a
  parser input to TCPDF and to browsers, so it never comes from a manager below site
  administration.
- On save, under a core lock (`\core\lock\lock_config`), `TCPDF_FONTS::addTTFfont()` converts it
  into a directory under `$CFG->dataroot` (shared storage), named with the file's content hash;
  `AddFont()` takes that path at render time, so no node keeps a local copy and a cold node or a
  fresh cron container reads the same files. A setting holds the list and a revision; the font
  list of the forms and of the editor reads it.
- The original file stays in a system-context file area and is served to the editor as a web font
  through `pluginfile`, with `nosniff`, to holders of `tool/certificate:manage` in some context.
- Deleting a font removes its file, its converted directory and its list entry in one helper,
  refused while an element uses it (the element would fall back to FreeSans silently otherwise);
  uninstall removes the directory.
- Checked on the mini cluster before merge (fleet: cluster-first).

## 9. Security design

The effect: **change the layout of a certificate template** (where its elements are, their size,
font, colour and alignment, which elements exist on a page), which every certificate issued or
regenerated from that template afterwards prints.

1. **Who may call it, and from where?** Holders of `tool/certificate:manage` in the template's
   context (system or category), logged in, never a guest, from `template.php`. Doors to the same
   effect: `edit_element_form` (a `dynamic_form`, reached by class name), the web services
   `update_element` and `delete_element`, the new `save_layout`, `create_element`,
   `duplicate_element`, `get_layout`, `template::duplicate()` and `page::duplicate()`, page
   deletion, and in E7 the model import. No core route writes these tables; templates are not in
   course backups (`mod_coursecertificate` stores only a template id: to confirm in E2 with
   `rg tool_certificate_ ~/dev/moodle-mod_coursecertificate/backup`). No task writes them. The
   Moodle App has no door.
2. **Which object decides the context?** The element row, through its page and template
   (`template::find_by_element_id()`); for a creation, the page row (`page` → `template`). The
   batch of `save_layout` carries a template id only as a key: every element id in the batch is
   loaded and must belong to that template, or the whole batch is refused. Services call
   `validate_context(context_system::instance())` as today, then `require_can_manage()` on the
   template's own context; `validate_context()` of a course is never used.
3. **Which facts does the decision read?** The capability, live, in the template's context; the
   element type's addability (subplugin enabled and `can_add()`), read at the call; the element's
   `editor_capabilities()`, from its class; the page's size for the bounds, from the page row. No
   cache answers any of them.
4. **Which other doors reach the same effect?** `rg -n "persistent\\\\element|tool_certificate_elements|->save\(\(object\)"`
   over `classes/` and `element/` lists them (to be run and counted in E1 and pinned in the pull
   request). Two rule functions, each called by every door: `element_helper::require_type_addable($type)`
   (G1: `edit_element_form` for a new element, `create_element`, the E7 import) and
   `layout_rules::clean_change(element $element, array $change): array`, which applies the
   allowlist, types, bounds and rounding of answer 5 (`save_layout`, `update_element`, the
   element form's validation for the same fields, the E7 import).
5. **What may the client post, and which fields are stored?** Per change: `id` (int, a key only),
   `posx`, `posy`, `width`, `height` (float, bounded as in section 6, two decimals, `height` only
   where `resize = both`), `font` (one of the font list's keys), `fontsize` (one of the size list's
   values), `colour` (`#rgb` or `#rrggbb`, lowercased), `refpoint` (0, 1 or 2), each only if the
   element's `editor_capabilities()` lists it. Name and `data` are written by the element's form
   only. A batch holds at most 200 changes and at most one change per element. `create_element`
   takes the page id, the type, a preset key from the type's closed map and a position; the
   preset's `data` is the server's. Nothing else is read.
6. **What does the interface do, in order?** Load (payload in the page) → drag or inspector edit
   → `save_layout` (one or more changes) → payload of the changed elements replaces the client's.
   Palette drop → `create_element` → new element's payload, or → element form with the position
   → submitted → `get_layout`. Duplicate → `duplicate_element` → payload. Undo → `save_layout`
   with the inverse changes. The server accepts each step alone; none depends on a previous
   request having happened.
7. **What is created, and what removes it?** Element rows (and their files, for a duplicate:
   `element::duplicate()` copies them), removed by the existing `element::delete()`, page and
   template deletion. Log rows of the new events. E6 adds font files, converted directories and a
   setting, removed by the font deletion helper and uninstall. No cache, no task.
8. **Where does a refusal happen?** Before any write: a batch is checked whole (membership, type
   addability, every field) and then written in one delegated transaction, all or nothing. An
   element id of another template and an id that does not exist give the same "not found"
   answer. The client reverts and reloads on any exception.
9. **What leaves the server, to whom, in which format?** The payload goes to the template's
   managers only, built from the allowlist of 5.1. Element names (`PARAM_TEXT`) travel as text
   props and React escapes them. `html` is the element's `render_html()`, server markup whose user
   text went through `format_text()` (cleaned; `tool/certificate:manage` has no `RISK_XSS`), and is
   the only markup the client injects (`dangerouslySetInnerHTML` on one component, nowhere else).
   Colours reach a `style` only after G2's check. The events carry ids, never values. The PDF
   preview is the existing same-origin page.

Refusal tests, written before each handler, each beside an accepted control in the same method:
a manager of category A posting an element of a template in category B; a batch mixing elements
of two templates; a disabled element type through `create_element` and through the form door
(G1); a preset key the type does not declare; a position outside the bounds; a colour carrying CSS
(G2); a `height` for an element whose `resize` is `width`; a guest and a user without the
capability. A mutation gate per guard (`mdl mutate --fast`, both database families). The
`security-diff-read` skill runs over each tier-3 diff before its push.

## 10. Cluster

Stages 1-5 and 7 keep nothing node-local: rows in the database, files in `filedir`, web fonts as
static files of the plugin. Stage 6 is the only one with derived files; section 8 keeps them on
the shared dataroot, keyed by content hash, built under a lock, and is checked on the mini
cluster.

## 11. Risks

- **Line breaking.** Browsers and TCPDF break lines differently even with the same font; the
  preview panel is the reference, and stage 4 measures the gap per element.
- **Extra elements.** Element subplugins outside this repository with `int` return types break on
  decimals (`TypeError`): the E1 sweep covers the fleet's, and the upgrade note names the change
  for third parties.
- **Upstream syncs.** The editor files are replaced and `install.xml` diverges on three fields;
  upstream touched the editor six times in three years.
- **React on one branch only.** `MOODLE_500_STABLE` keeps the jQuery editor; a fix to element
  rendering lands on both branches, a fix to the editor on one.
