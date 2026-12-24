# Changelog

## Unreleased
### Security
- In a course with separate groups, a teacher who does not access all groups views, regenerates and revokes only the
  certificates of learners in their own groups, by id, by code and in the issues report of a course's template: the rule
  of the issue form and of the course certificate activity's report. The certificate of an activity follows that
  activity's group mode and grouping, any other the course's. The certificate of a learner who left the group is left to
  who accesses all groups; a regeneration the teacher queued skips it
- A session made by "Log in as" from inside a course reads the user's certificates of that course only: "My
  certificates", its download, the Moodle App page and the certificate itself
- A certificate revoked, or erased by a privacy request, while it is being drawn leaves no PDF behind and is not sent to
  its former holder; the upgrade removes the files such cases left
- The privacy metadata declares every column of the issued certificates, and the export carries the data stored with each
  one (the name printed and what the issuing plugin kept) under a new key, `storeddata`, with its course, component,
  notified and archived marks. `data` stays the custom field values
- The issue lists of a template and of a course may be sorted by a user's name fields and the identity fields the
  viewer may see there, and by no other user field: the email the lists select for the avatar is not a sort key when
  the viewer may not see it, since the order would tell it
- Issuing by hand: the user selector of the issue form offers, for a course template, only the users actively
  enrolled in the course, and in a course with separate groups only the members of the teacher's own groups unless
  they access all groups; it shows identity fields and full names as the template's context allows, and returns at
  most 101 users whatever limit a request asks. The form issues only those users (never a deleted user, the guest, or
  one outside the course), refuses a submission naming more than 100 users before issuing any, and answers alike for a
  user id that names nobody and for a user it refuses. The selector answers alike for a missing template and a refused
  one, and validates the system context instead of logging the caller into the template's course
- A paragraph's certificate variables of user fields are offered and accepted as the template's own context allows,
  not as any other category the author manages does
- The verification page escapes the holder's name and the certificate's name; the user field element prints a
  column of the user table as text on the PDF and in the editor; the names of templates and elements are escaped once
  where they are printed as HTML (links, inplace editables, the duplicate confirmation, the report's template filter)
  and the confirmations and dialogue titles of the template editor and list escape the name they show
- The Moodle App page of the user's certificates no longer writes template and course names into its template, which
  the app compiles as Angular: the names and the file's URL are passed as the page's data
- The privacy export writes nothing unless the system context, where the issues are declared, is approved
- The element types page refuses a name that is no installed element type before writing any setting (moving such a
  name moved the first type of the list)
- The page editor builds the titles of its "Edit" links on the server and the template escapes them once: an element's
  name no longer passes through core's string helper, whose output is printed unescaped
- The GitHub workflow pins its actions to commit SHAs
- The issue form answers alike for a template id that names no template and for one the caller may not issue, and
  validates the system context instead of logging the caller into the template's course; a value of its users field
  that is a list is refused like a user who may not get the certificate, instead of ending in an error
- The delete and duplicate links of the templates list carry the template's name as the page shows it (a multilang
  name no longer reaches the dialogue as markup)
- The issues report is shown only in its template's own context, or in a course certificate activity for the
  activity's own template; a context or template id the request names no longer widens it to other templates' issues
- The template details form saves a template only in a context where the user manages templates: a course template
  stays in its course, a system or category template moves only to a category of the picker, and a new template
  needs a category of the picker. "New certificate template" on a course page now creates the template in the
  course's category (the picker starts there), where the course page lists it; it used to create a course template
  no list showed, which the details form then moved to the system context without asking
- Regenerating issue files decides each issue by its own template and course, never by a template id posted beside
  it; the queued regeneration runs as the user who asked for it and checks each issue again. Duplicating a template
  from the category picker asks the same right in the target as the duplicate web service
- The PDF no longer fetches what a template's text or SVG image names: an `<img>` or a stylesheet `<link>` in the
  text of an element is left out, and an SVG keeps only the PNG, JPEG or GIF images written into it, so a template
  author cannot make the server read an internal address or a local file. An SVG that is not well-formed XML is not
  drawn. The image element keeps its file manager's limits when it saves the upload
- An element type the administrator disabled can no longer be added through the element form, and its certificate
  variables are neither offered nor printed
- The user field element and its `{{user:...}}` variables offer an author only the fields core would show them about
  another user: the identity fields the site shows ("Show user identity") with "View user identity", any of them with
  "View user full information", fields the site hides with the right to see them, and a custom profile field by its
  visibility. A field an element already prints stays
- A regeneration reads the issue's data again before it builds the PDF and writes back only that column: a task that
  loaded the issue before a privacy erasure no longer brings the erased values back
- Digital signature element: the passphrase of the signing key is stored encrypted (`\core\encryption`) and is never
  sent back to the form or to the browser; the field is empty on edit, and left empty it keeps the stored passphrase.
  The upgrade to 2026121404 encrypts the passphrases stored in plain text; one not yet encrypted is still read. The
  signing certificate file, which holds the private key, is no longer served by `pluginfile.php`, nor copied into the
  draft area of a manager who edits or duplicates the element: the form names the stored file and offers an empty file
  manager for a replacement and a box to remove it, and an empty file manager keeps the stored file. The element form's
  answer and the template editor's export no longer carry the element's stored settings. A passphrase the site's
  key cannot decrypt (a node with its own secret directory, a database restored without its data directory) leaves
  the PDF unsigned, with a debugging message, instead of failing the PDF after the issue was stored; the README says
  the secret directory must be shared by every node
- An image file is drawn by what its bytes are, not by its name: a PNG, JPEG or GIF as a raster, anything else read as
  an SVG only after the fetching images are taken out, and bytes that are neither are not drawn, so an SVG named
  `.png` no longer reaches TCPDF's own SVG reader. The image element reads its stored file coordinates again and
  draws only a shared image, whatever an older or duplicated row names
- The PDF reads no file an SVG names in a spelling the old filter missed: an `image` element with any namespace
  prefix (`<x:image>`, `<a:b:image>`, the way TCPDF reads the name) is dropped unless it embeds a PNG, JPEG or GIF,
  judged by the image's content and not by the type it declares; an SVG with a document type declaration is not drawn
- Managing templates in a course asks for the same active way into the course as issuing (`can_manage()`): a teacher
  whose enrolment is suspended or ended no longer edits, moves, deletes, duplicates, renames or previews the course's
  templates, opens their files, or opens the course's templates page. The template details page needs the right to
  manage the template, not only to issue it. The element and template web services, the inline renaming and the
  element files answer an id that names nothing as they answer one the user may not manage, from the system context,
  so they tell nobody which ids exist or which course a template belongs to; so do the template editor's forms (page,
  element, duplicate, details), the template page and the details page, which used to fail differently for a missing id
- New setting "Verifiers download the certificate" (on by default, the previous behaviour): unchecked, a person who
  verifies a code sees the verification result but not the PDF, which only its holder and the staff who may view the
  certificate open. The certificate file answers a code that names no issue as one the reader may not download
- The image and digital signature elements reference only a shared image (system context, `tool_certificate`,
  `image`) whatever file id a save names; the digital signature element no longer stores a signing file named by id.
  Uploading shared images applies the upload form's limits (subfolders, number of files, size) on save; the types
  are checked by the upload form's validation
- Verification codes take every random character from PHP's cryptographic generator (`random_int()`), in the same
  shape, so every code issued before stays valid. The verification page is not rate limited: Moodle has no request
  limiter a plugin can use, and the README says how a site limits it in front of Moodle
- Issuing, regenerating and revoking in a course asks for an active way into the course besides the capability: a
  teacher whose enrolment is suspended or ended keeps the course role, and a course open to guests without a password
  let them in. The revoke and regenerate web services validate the system context, as the renew form does, instead of
  logging the caller into the issue's course
- Reading certificates in a course asks for the same active way into the course as issuing: a teacher whose enrolment
  is suspended or ended no longer opens a learner's certificate page, lists the course's issues in the course
  certificate activity's report, or lists templates there (`can_view_issue()`, `can_view_list()`,
  `can_view_all_certificates()` and `can_view_templates_in_context()` in a course context or below). A holder's own
  certificate, the verify capability and the site and category contexts are unchanged
- The renew form and the revoke and regenerate web services answer an issue id that names no issue as they answer an
  issue the user may not change, so they tell nobody which ids exist; the renew form refuses a request naming more than
  1000 issues before reading any
- Deleting a user's data through the privacy API, and deleting a course, also delete the custom field values stored with
  each issue (the course name, the grade and the other certificate fields), as revoking does; the export carries each
  issue's PDF, and the metadata names the custom field and file subsystems
- The certificate page answers "Not found" alike for a preview of a missing template and of one the user does not
  manage (a missing one showed a database error, a refused one a blank page), and reads an unknown code without a PHP
  warning
- Capabilities declare their risks: `manage` and `image` XSS and configuration, `issue` personal data and spam,
  `viewallcertificates` personal data
- A certificate whose PDF fails midway no longer leaves the rest of the request in the certificate's language, nor a
  Workplace tenant's configuration pushed
- Digital signature element: the save keeps at most one image and one signature file, in no subfolder and within the
  course's size limit, as the form's file managers allow (the draft save enforces the number of files, their size
  and subfolders, not the accepted file types); a request that skipped the form stored every file of its draft areas
- The Marketplace release workflow pins the called workflow to a commit and declares read-only permissions
- Custom reports (report builder): the template name column escapes the name once, as the HTML cell it is, and
  formats it in the template's own context instead of the site's
- The issue lists (`certificate::get_issues_for_template()`, `get_issues_for_course()`, `get_issues_for_user()`)
  accept only a comma list of listed columns with an optional direction as their sort, and throw a
  `coding_exception` for anything else; no caller passed user input
- Moving an element (`tool_certificate_update_element`) refuses a position beyond its page's width or height, or
  further off the top or left edge than the page's own size (the editor lets an element sit partly off those edges),
  before writing
- The issues page answers a template id that names nothing as it answers one whose issues the user may not view
- Digital signature element: removing the signing certificate removes its encrypted passphrase from the element's data
  in the same save
- The pages of a template pass the escaped name to the page heading on purpose. This was not exploitable: core cleans
  a heading set without formatting, so the plain name printed the same
### Fixed
- **A certificate stored as an empty file is drawn when it is opened.** Such a file was served for ever as a blank
  download. The PDF is now drawn from the template, archived certificates included, one request at a time; the holder is
  not written to again. A regeneration does the same, also when a newer drawing left the empty file
- Certificates issued by the same request that made their template no longer come out empty, or without a page added
  after the template was first read: this is what stored the empty files
- The last page of a template cannot be deleted, whatever a request asks; the editor never offered it. A certificate
  that is still empty, because its template has no pages, is answered as a file that is not there
- Restoring or importing into a course after deleting its contents no longer deletes the certificates issued in it: they
  are deleted when the course itself is
- The regeneration of many certificates goes on after one that fails, and an attempt after a failure or an interrupted
  run continues where it stopped, so it writes to nobody twice. The ones that failed are tried again, alone, by the
  next attempts of the task; a run ends after 100 new failures. Requests that wait in the queue together, whoever made
  them and in whatever order they run, write once to each holder, and so does the action of one certificate meanwhile:
  each certificate records the regeneration that drew its PDF and the one the last message was about. A request passes
  over a certificate regenerated since it was made, unless it sends messages and nobody wrote to the holder since: it
  draws that PDF again and sends it. No regeneration draws over the PDF of a process that started after its own, whose
  settings may be newer: it sends that one. A request made while another runs does all of that run's certificates
  again, with a message to their holders, and is taken by a cron process that starts after it: a site setting
  corrected before a regeneration is asked for is in the PDF, and an older request still running does not bring the
  old one back. A certificate issued after the request is no part of it. A certificate whose new PDF cannot be stored
  keeps the old one, and one whose PDF is missing is regenerated as any other: the name on the verification page
  follows the PDF, and the event is logged. The user picture element prints nothing for a deleted user whose context
  core removed, and a deleted user gets no message
- WebP images are printed again, as PNG, which keeps their transparency, where PHP's GD library reads WebP. The image and
  digital signature elements and the shared images form refuse a new image a certificate cannot print (a compressed SVG,
  an SVG with a document type, a WebP without that support) instead of leaving it out of the PDF; one stored before stays
- A template that lived in a course moves to the system context when the course is deleted, alone or with its category,
  offered to no other course, and one whose context is already gone (moved there by the upgrade) no longer ends the
  verification page, "My certificates", the app page and custom reports in an error
- Issuing by hand: a user who holds a valid certificate of the template is neither offered nor accepted when they also
  hold an expired one, and two submissions at the same time issue one certificate. A certificate that fails does not stop
  the ones after it, and the form says how many failed
- "Share on LinkedIn" sends no expiry for a certificate stored without one (it sent the current month), and sends the
  template's name as the page shows it, on the web and in the app
- The message about an issued or regenerated certificate is written in its recipient's language, not in that of who
  issued it, also when "Issue certificates in user language" is off and the PDF is in the site's
- Two requests that store the same certificate at once no longer end in an error that lost the message
- The template editor saves a centred or right-aligned element dragged partly past the page's right edge, as it does past
  the other edges, and puts an element back where it is stored when a move is refused
- Deleting a template deletes its certificates first, 500 at a time, so a deletion a time limit interrupts leaves a
  template that still prints and can be deleted again. A regeneration never replaces a stored PDF with an empty one
- The custom field values stored with a certificate issued outside a course follow its template to another category, so
  the certificate is still printed and exported once the old category is deleted; the upgrade moves the ones left behind.
  The values courses and other components keep in a category of shared custom fields (Moodle 5.1) stay where they are
- README: deleting a course deletes the certificates issued in it, as the plugin has always done; it said they stay
- The privacy export keeps two issues of one template apart, each in a folder named after its code; the second
  overwrote the first
- The template search reads `%` and `_` as text, not as wildcards
- Paragraph element: a font size below 25% of the element's and a line height below 0.5 are removed, so no text
  prints too small to read or over another line
- The colour picker's hidden label uses Bootstrap 5's `visually-hidden` class instead of the deprecated `accesshide`
- Paragraph element: a preview that carries an unsaved issue (the course certificate activity's preview) prints the
  values that issue holds, as the fields element does; it printed each field's preview value
- A list in a box too narrow for its indents no longer makes the PDF add pages until the server runs out of memory:
  every element that prints a text (a text-area field of the dynamic fields element, a user's profile field, the
  text element) prints such a list as lines, as the paragraph element already did. A box needs two indents more than
  the list is deep; a site that uninstalled the paragraph element keeps the old behaviour
- Paragraph element: the certificate fields of an issue (`{{field:coursefullname}}` and the others) are offered and
  accepted before the first certificate is issued, and so is a new course custom field
- The dates of the date element and of the date variables are written in the site's time zone; they were in the time
  zone of whoever or whatever generated the PDF, so the same certificate could show two different days
### Added
- "Preview certificate" button on a template's page, to the left of "New page": it opens the template's PDF
  preview in a new tab, the same preview the templates list offers
- Paragraph element: the padding of a table's cells, by the table's `cellpadding` or `padding`, else the first cell's
  `padding`: px, pt or mm, at most 40 px, 2 px when none is asked for. Every cell of a table is padded alike
- Paragraph element (`certificateelement_paragraph`): a formatted text (a small HTML allowlist with lists and
  tables; a table has a grid when it has a border, its cells keep column spans and widths in percent, a list with no
  room in the box prints as lines, and headings each start a line) in a box with a width and a height, with
  variables such as `{{user:fullname}}` or `{{issue:date|strftimedatefullshort}}` for the values the other elements
  print. Each value is the issued user's, whoever or whatever generates the PDF (a filter such as FilterCodes reads
  the person generating it, the administrator on cron). A text that does not fit shrinks its font or overflows, by
  the element's setting
- Hook `\tool_certificate\hook\collect_variables`: any plugin can declare certificate variables. The user field, legal
  name, date, code and dynamic fields elements declare theirs with the code they print with, so each variable keeps its
  element's rule (user fields read at generation, issue and stored fields as issued). A text-area certificate field, such as a
  course's text-area custom field, keeps its lists, tables and formatting in the paragraph
- Variables `course:startdate` and `course:enddate`: an issue in a course stores both dates when it is created; an
  issue older than this reads the course as it is
- User field element: the username can be printed on a certificate
- Legal name element (`certificateelement_legalname`): prints the first and last name in the language's order,
  whatever the site's full name format (for sites whose `fullnamedisplay` shows another name, such as `alternatename`)
### Changed
- The paragraph element's help for its text lists every tag, attribute and style the certificate prints, and what
  becomes of the rest: lists keep their bullets and numbers, tables their border, padding, column spans and widths,
  titles and other blocks only their line, and links only their text
- Web service classes and `lib.php` use `core_external` instead of the deprecated `lib/externallib.php`
  (port of upstream WPOS-207, moodle-tool_certificate#74)
- Tests: PHPUnit attributes instead of doc-comment metadata
- Behat: "the following certificate templates exist" gives a template one page unless `numberofpages` says otherwise, as
  the form does, so a scenario that opens a certificate gets a PDF and not a page that says the file is not found
- CI: Behat waits twice as long, for 5.3's slow TinyMCE setup on hosted runners
### Fixed
- Paragraph element: the save check reads the text as it prints too, so a variable template authors may not
  choose is refused when its braces are written as character references or are split by a comment or a tag the
  cleaning removes. A variable only a filter would form (by removing the markup between its braces) prints no
  value
- Fields element (`certificateelement_program`): a preview that carries an unsaved issue (the course certificate
  activity's preview) prints the values that issue holds, the course's name and custom fields among them, instead of
  each field's preview value; a field the issue does not name keeps its preview value
- Manage certificate templates: the site course is the system level again. Both checks compared its id strictly with
  `SITEID`, which is a string, so the templates report was always created in the site course's context, and
  `?courseid=` with the site course's id opened the course variant of the page. Filters saved on the system page
  start empty once.
- Manage certificate templates: the page of a course asks for entry to the course, as core's course pages do, so a
  template manager who may not enter a course no longer sees its name; `?courseid=0` opens the system page instead of
  failing.

## 5.0.13 - 2026-12-08
### Fixed
- Improved support for Moodle 5.3
### Changed
- Internal CI updates

## 5.0.12 - 2026-11-10
### Added
- Added support for Moodle 5.3
### Fixed
- Backwards compatibility fix for the launcher icon

## 5.0.11+uai.1 - 2026-10-24
### Added
- Support for Moodle 5.3 (fork branch MOODLE_503_STABLE, supported = [500, 503])

## 5.0.11 - 2026-10-06
### Changed
- Brand new icon

## 5.0.10 - 2026-09-15
### Fixed
- Course navigation access for teachers
- Certificate regeneration for course teachers
- Accessibility improvements in forms

## 5.0.9 - 2026-08-11
### Fixed
- Fixed the expiration duration form element name
- Even more UI glitches squashed in page/template editor

## 5.0.8 - 2026-06-09
### Fixed
- Fixed some more UI glitches in editor on narrow screens

## 5.0.7 - 2026-04-21
### Added
- Added support for Moodle 5.2
### Fixed
- Fixed UI spacing glitches in template editor
### Changed
- Added pagination to user selector autocomplete element to improve performance

## 5.0.6 - 2026-02-13
### Fixed
- Fixed redundant string formatting of user profile fields in certificates

## 5.0.4 - 2025-12-09
### Added
- Added bulk certificate regeneration
### Changed
- Updated all time and date handling to use the new Clock API
- Compatibility with latest codechecker standards
### Fixed
- Fixed exception when editing a certificate on a new site

## 5.0.3 - 2025-10-07
### Added
- Added support for Moodle 5.1

## 5.0.2 - 2025-08-12
### Added
- Added mobile app version of "My certificates"
### Fixed
- Fixed issue where bulk PDF generation could fill up local temporary directory

## 5.0.1 - 2025-06-10
### Fixed
- Fixed an issue where course navigation was not working correctly when viewing a certificate

## 5.0 - 2025-04-14
### Added
- Added support for Moodle 5.0

## 4.5.3 - 2025-03-18
### Fixed
- behat tests checking that certificate opens in a new window failing with selenium/standalone-chrome:4

## 4.5.1 - 2024-12-10
### Fixed
- issuing scheduled task throws exception on already created file under a race condition

## 4.5 - 2024-11-05
### Fixed
- Replaced icons that are no longer correct in Moodle 4.5 leaving compatibility with previous versions

## 4.4.4 - 2024-10-08
### Added
- Compatibility with Moodle 4.5; Updates to version testing matrices
### Fixed
- Fixed memory leak when generating a lot of certificates

## 4.4.3 - 2024-09-03
### Changed
- Only changes to automatic testing scripts

## 4.4.2 - 2024-08-13
### Fixed
- Failing behat tests because of incorrect table headers

## 4.4.1 - 2024-06-11
### Fixed
- fixed implicit nullable parameter declaration deprecated in PHP 8.4
  (new coding style check)

## 4.4 - 2024-05-21
### Added
- Add cohort entity to issued certificates datasource

## 4.3.4 - 2024-04-23
### Added
- Added a new issued certificate regenerated event.
- Compatibility with Moodle 4.4, added to the testing matrix
### Fixed
- Coding style fixes to comply with moodle-plugin-ci 4.4.0

## 4.3.2 - 2023-12-28
### Added
- When creating a link for LinkedIn allow to choose whether it's a link to
  the certificate verification page or the certificate PDF itself.

## 4.3 - 2023-11-09
### Added
- Testing on Workplace 4.3
- Added missing SVG icons
### Changed
- Coding style fixes

## 4.2.3 - 2023-10-10
### Changed
- Coding style fixes
- Included LMS 4.3 and PHP 8.2 in the GHA testing matrix

## 4.2.2 - 2023-08-22
### Changed
- Reportbuilder source "Certificate issues" no longer automatically checks
  current user permission to access the certificate templates. The similar
  manual condition was added in the upgrade script to all existing reports
  to prevent change in behaviour. New reports will not have this condition.

  This allows to create reports such as "My certificates" visible to any
  users including those who can not view or edit the templates.

## 4.2 - 2023-05-30
### Changed
- Removed strings: entitycertificateissues, errornopermissionissuecertificate, expires,
  issuedon, issuenewcertificates, mappingerrorcertificateheader, mappingerrorcertificatelog,
  nopermissionform, outcomecertificate, outcomecertificatedescription, point, receiveddate,
  selectcertificate, toomanycertificatestoshow, type
- Deprecated strings: editcertificate, issuenewcertificate, nopermissionform

## 4.1.3 - 2023-04-25
### Added
- Compatibility with Moodle LMS 4.2
- Compatibility with PHP 8.1 for Moodle LMS 4.1 and 4.2
### Fixed
- Prevent debugging messages about missing leftmargin and rightmargin field types

## 4.1.2 - 2023-03-14
### Added
- Setting to skip some text filters when generating PDFs
- Added support for certificate elements plugins settings
### Changed
- Added a new integer parameter to `tool_certificate_generator::issue` to specify the certificate issue courseid
- Moved certificate issuing event before email is sent, so event processor can make changes (CONTRIB-8867).
### Fixed
- Fix exception on view certificate templates page due to duplicated alias (CONTRIB-9211)

## 4.1.1 - 2023-01-17
### Changed
- Automated tests fixes

## 4.0.5+ - 2023-01-11
### Changed
- Certificates PDFs now always open in a new tab
### Removed
- Removed "Modal forms" functionality since it is now implemented in core -
  web service `tool_certificate_modal_form`, JS modules: `tool_certificate/modal_form`,
  class `tool_certificate/modal_form`

## 4.0.5 - 2022-11-15
### Changed
- Compatibility with Moodle LMS 4.1

## 4.0.4+ (2022101400)
### Fixed
- Removed no longer existing user profile fields from the element form (Twitter/ICQ/etc)

## 4.0.4 (2022091300)
### Changed
- Forms in the popups now use core dynamic forms
- Easier navigation between editing template and issued certificates

## 4.0.3 (2022082400)
### Fixed
- Fixed bug with the reportbuilder reports showing 'source unavailable' error to some users.

### Changed
- Add lock when generating certificate
- Convert certificates to use core reportbuilder system reports

## 4.0.2 (2022071200)
### Added
- Course certificates may be archived when a course is reset allowing to receive more than one
  certificate per user in the same course

## 4.0.1 (2022051000)
### Changed
- Prevent race condition resulting in issuing course certificate twice

## 4.0.0 (2022042000)
### Changed
- This version of the plugin is only for Moodle LMS 4.0 and above

## 3.11.6 (2022031500)
### Added
- Setting 'Show share on LinkedIn'. When enabled users can add their certificates to LinkedIn
  from the 'My certificates' page in their profile
- Show identity fields in the list of issued certificates
- Allow relative dates for expiry dates (i.e. 1 year after issue)

## 3.11.5 (2022011800)
### Added
- Added mobile support to mod_coursecertificate (small changes required in this plugin)

### Changed
- Compliance with codechecker v3.0.5

## 3.11.1 (2021072000)
### Changed
- Shared image types are now limited to "web_image". Non "web_image" images previously uploaded
  did not work properly.

## 3.11 (2021060800)
### Changed
- Compatibility with Moodle 3.9 - 3.11

## 3.10.4 (2021051100)
### Changed
- New index allowing to search for certificates quicker
- Fixes to coding style to make new version of codechecker happy

## 3.10.1+ (2021020800)
### Changed
- Small UI changes in forms displaying metric system
- Viewing and previewing certificates now open a new browser tab

## 3.10.1 (2021011900)
### Changed
- Fixed issue when moving/deleting categories that contained certificates. All pages/elements
  and issued certificates are now handled correctly
- Fixed issue when generating certificate codes with firstname/lastname with non-latin characters.
  All non-latin characters are now converted for the code.

## 3.10+ (2020121700)
### Changed
- Fixed a bug in how a 'Text area' course custom field is handled in the certificate templates
- Fixed occasional double modal popups when editing templates
- Small visual fixes in the template editing UI

## Previous versions
Changelog was not maintained before version 3.10
