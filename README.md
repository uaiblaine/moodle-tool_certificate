Certificate manager
===================

This plugin allows users to create certificate templates on the system and course category levels.
Certificate templates can have user fields such as user name, profile picture, etc, and also
additional dynamic fields that are added by the issuer (through API).

The built-in interface allows users to issue certificates manually and browse the issued certificates.

A verification code / link / QR code can be added to the certificate template. Certificates can be
verified by unauthenticated users even on sites with forced login and no guest access.

Other plugins can depend on this plugin to issue certificates based on some criteria, for
example **Course certificates (mod_coursecertificate)** is an activity module that will automatically
issue certificates when the student satisfies the access restrictions. The mod_coursecertificate
plugin will send the course name and completion information to the tool_certificate plugin, so
if these fields are included in the template, they will be displayed on the certificate.

Acknowledgements and history
----------------------------

This plugin was originally copied from mod_customcert plugin. Big thanks to Mark Nelson for all the
work on it.

Certificate manager has a different approach to storing templates and issuing certificates. It is
completely independent of mod_customcert and both plugins can be used at the same time without
any conflicts.

There are a lot of similarities but there are also significant structural differences, such as:

- Templates are designed on system and course category levels (and not inside the courses)
- Allows viewing cross-course reports on issued certificates
- Allows issuing certificates manually and not linked to any courses
- Provides API to issue certificates from other plugins with customisable dynamic fields
- Generated PDFs are stored and contain information as it was at the moment when the certificate
  was issued; certificate is still available even if user data is changed, the course is reset or
  its contents are deleted by a restore, etc. Deleting the course itself deletes the certificates
  issued in it, with their PDFs and their verification; certificates issued outside a course stay
- Has some improvements to the UX
- It is not a course activity plugin but an admin tool plugin (see also mod_coursecertificate)

API
---

As mentioned above, this plugin works best in combination with other plugins. For example, in
Moodle Workplace it is used by Dynamic rules to automatically issue certificates on completion
of Programs, Certifications and Courses. Information about those programs, certifications and
courses is added to the issue data.

Plugins can implement a callback in lib.php:

    function PLUGINNAME_tool_certificate_fields() {}

In this callback the plugin can define additional fields that the plugin can send. The Certificate
Manager then will make these fields available in the Template designer. You can find an example
of this callback in mod_coursecertificate.

To retrieve a list of templates available in the context:

    \tool_certificate\permission::get_visible_templates($context)

To issue certificate:

    $template = \tool_certificate\template::instance($templateid);
    $template->issue_certificate(....)

Paragraph element and certificate variables
-------------------------------------------

The **Paragraph** element (`certificateelement_paragraph`) prints a formatted text in a box of a given width and
height. Its text is HTML limited to `<b>`, `<strong>`, `<i>`, `<em>`, `<u>`, `<sup>`, `<sub>`, `<small>`, `<span>`,
`<p>`, `<div>`, `<br>`, lists (`<ul>`, `<ol>`, `<li>`) and tables (`<table>`, `<thead>`, `<tbody>`, `<tfoot>`,
`<tr>`, `<th>`, `<td>`), with inline styles for colour, weight, italics, underline, alignment, capitalisation,
line height and a relative font size; images, links and every other tag or style are removed, the text of a removed
tag kept. A table has a grid when it has a border; its cells keep their column spans and their widths in percent
(cells merged across rows print apart, the lower ones empty), and short rows are filled with empty cells. The padding
of its cells is the table's `cellpadding` or `padding` (in px, pt or mm, a bare number being px, at most 40 px; with
several values the first), else the first cell's `padding`, else 2 px: every cell of a table is padded alike. A cell holds
lines of text: a list or paragraphs in a cell print as lines, items with a bullet or their number. A table inside a
list or a table, with more than 20 columns or past 1000 cells prints as lines. A list is drawn as one when the box is
a few indents wide (at 12 pt, about 4 cm for one level and 1.3 cm more for each level below); otherwise its items
print as lines, with their bullets or numbers. A list stays at the left of a centred text. Headings and other block
tags become a `<div>` each, so pasted text does not run together. A text that does not fit the box either shrinks its
font down to a chosen size or overflows, by the element's setting.

The text takes variables for the values the other elements print, for example:

    A escola certifica que<br><b>{{user:fullname}}</b><br>CPF nº. <i>{{user:profile_cpf}}</i>,
    concluiu o curso {{field:coursefullname}}, de {{course:startdate}} a {{field:coursecompletiondate}}.

Each value is the issued user's, whoever or whatever generates the PDF (a manual issue, the cron, a regeneration).
A filter such as FilterCodes cannot do this: filters read the user running the request, the administrator on cron.

| Group | Variables | Read |
|---|---|---|
| `user:` | `fullname`, `firstname`, `lastname`, `email`, `username`, `idnumber`, `institution`, `department`, ... (the user field element's columns), `profile_<shortname>` per custom profile field, `legalname` | when the PDF is generated, as the user field and legal name elements read them |
| `issue:` | `date`, `expiry`, `code`, `verifyurl` | from the issue |
| `field:` | `<shortname>` per certificate custom field visible on templates (`coursefullname`, `coursecompletiondate`, `coursegrade`, ...) | the values the issuing plugin stored with the issue |
| `course:` | `startdate`, `enddate` | copied into the issue's data when it is created in a course |

A variable of a text-area field (a course's text-area custom field, such as a syllabus, reaches the certificate this
way) keeps its formatting, reduced to the same tags and styles without font sizes; any other value prints as text.

A date takes a format after a bar: `{{issue:date|strftimedatefullshort}}`. The element's form lists the variables
and refuses a text that names an unknown one, or a custom field not visible on templates; a text saved before a field
was hidden still prints it, as the dynamic field element does.

Other plugins add variables through the hook `\tool_certificate\hook\collect_variables`: register a callback in
`db/hooks.php` and call `$hook->add(new \tool_certificate\local\variable($key, $label, $group, $resolver))`, where
`$resolver($user, $issue, $preview, $format)` returns plain text. In a preview, `$issue` is null or the unsaved issue
the preview carries (the course certificate activity's preview), so a resolver that shows a placeholder in every
preview checks `$preview` first. On a site whose tool_certificate has no such hook, core never calls the callback.

The element stores no personal data. The course dates are stored in `tool_certificate_issues.data`, beside the
user's full name the issue already keeps there.

Security notes
--------------

- **Digital signature.** The passphrase of the signing certificate's private key is stored encrypted with the site's
  key (`\core\encryption`, kept in the site data directory) in `tool_certificate_elements.data`, and is never shown
  again: the element's form leaves the field empty, and an empty field keeps the stored passphrase. The upgrade to
  2026121404 encrypts the passphrases stored before in plain text. A site that replaces or loses its key can no longer
  sign: the PDFs are issued unsigned, with a debugging message, until the passphrase is entered again in each digital
  signature element. The key lives in `$CFG->secretdataroot` (by default `$CFG->dataroot/secret`), so that directory
  must be shared by every web node and by cron, and restored with the database. The signing certificate file, which
  holds the private key, is no longer served by the plugin's file serving (`pluginfile.php`), nor copied into the
  draft area of a manager who edits or duplicates the element; the PDF reads it. The element's form names the stored
  file and offers an empty file manager for a replacement and a box to remove it.
- **Verification codes.** A code is ten random digits and two letters or digits, from PHP's cryptographic generator. The
  verification page (`index.php`) and the certificate page given a code (`view.php`) answer whoever holds
  `tool/certificate:verify` (guests by default) and are not rate limited: Moodle has no request limiter a plugin can
  use, so a site that wants one sets it in front of Moodle, on the web server or the proxy, for
  `/admin/tool/certificate/index.php` and `/admin/tool/certificate/view.php`. The setting "Verifiers download the
  certificate" (`tool_certificate/verifierdownload`, on by default) decides whether a verifier also opens the PDF;
  off, verifying shows the result only, and the PDF stays with its holder and the staff who may view the certificate.
  Turn it off on a site that grants `tool/certificate:verify` to guests or runs several tenants, and rate-limit those
  two pages per IP at the reverse proxy or the WAF: codes keep their historical format, which is no secret on its own.
- **Regeneration.** One request regenerates at most 1000 issued certificates; a request that names more is refused
  before any is read. A queued request passes over a certificate regenerated since it was made, unless it sends
  messages and nobody wrote to the holder since: it draws that PDF again and sends it. No regeneration draws over the
  PDF of a process that started after its own, whose settings may be newer: it sends that one. Requests that wait in
  the queue together write once to each holder. A request made while another runs does again all that the running one
  does, and writes to those holders again: the running one keeps the site's settings of its start. A request also
  makes the cron processes that run at that moment end after their current task, as purging the caches does, and the
  next cron takes it with the site's current settings.
- **Empty files.** A certificate whose stored PDF is an empty file is drawn when somebody opens it, as one whose file is
  missing, archived or not; its holder is not written to. While its template has no pages there is nothing to draw, and
  the file is answered as not found.
- **Separate groups.** In a course with separate groups, a teacher who does not access all groups (`moodle/site:accessallgroups`)
  views, regenerates and revokes only the certificates of the members of their own groups. The course certificate
  activity's own group mode decides for the certificates it issued. Verifying a code asks no group.
- **Personal data.** `tool_certificate_issues` keeps, for each certificate, its holder, template, course, code, dates, the
  component that issued it, whether the holder was notified and whether it was archived, and in `data` the holder's full
  name as printed, what the issuing plugin stored and when the certificate was last regenerated and its holder told. They
  stay until the certificate is revoked, its template or its course is deleted, or a privacy request erases them.
