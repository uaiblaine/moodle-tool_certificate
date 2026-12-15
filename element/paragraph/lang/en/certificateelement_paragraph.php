<?php
// This file is part of the tool_certificate plugin for Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Strings for component 'certificateelement_paragraph', language 'en'.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['alignjustify'] = 'Justified';
$string['boxheight'] = 'Height';
$string['boxheight_help'] = 'The height of the box the text prints in, in millimetres.

* With "If the text does not fit" set to "Shrink the font", the text never prints below the box while it fits at the smallest font size.
* "Vertical alignment" places a shorter text inside this height.

**Example**: 40 for a paragraph of four or five lines at 12 points.';
$string['boxwidth'] = 'Width';
$string['boxwidth_help'] = 'The width of the box the text prints in, in millimetres. Lines break at this width.

**Example**: 160 on an A4 page in landscape, leaving the margins free.';
$string['errorboxheight'] = 'Enter a height from 1 to {$a} mm, the height of the page.';
$string['errorboxwidth'] = 'Enter a width from 1 to {$a} mm, the width of the page.';
$string['errorlineheight'] = 'Enter a line height from {$a->min} to {$a->max}.';
$string['errorminfontsize'] = 'Enter a size from {$a->min} to {$a->max}, the font size of the element.';
$string['errortextlength'] = 'The text can have at most {$a} characters.';
$string['errorvariables'] = 'These are not variables of this site, or use a format the variable does not have: {$a}';
$string['insertvariable'] = 'Insert a variable';
$string['insertvariable_help'] = 'Puts the chosen variable in the text, where the cursor is. A variable prints a value of the person the certificate is for.

* **User** fields are read when the PDF is generated, as the user field element reads them: a regenerated certificate prints the current name.
* **Certificate** values (issue date, expiry date, code, verification URL) and **Course** dates are those of the issue.
* **Certificate custom fields** (course name, completion date, grade) are the values stored when the certificate was issued.

A date takes a format after a bar: strftimedate, strftimedatefullshort, strftimedatefullshortwleadingzero, strftimedateshort, strftimedaydate, strftimedayshort or strftimemonthyear.

**Example**: {{issue:date|strftimedatefullshort}} prints the issue date as 14/12/26.';
$string['lineheight'] = 'Line height';
$string['lineheight_help'] = 'The distance between lines, as a multiple of the font size.

* **1** sets the lines close together.
* **1.25** is the usual spacing.
* **1.5** or more leaves room between lines, for a short text in a tall box.

**Example**: 1.25.';
$string['minfontsize'] = 'Smallest font size';
$string['minfontsize_help'] = 'The size, in points, the font may shrink to so that the text fits the box.

* A text that does not fit even at this size prints at this size, past the bottom of the box.

**Example**: 8, for a 12-point paragraph whose course names are sometimes long.';
$string['overflow'] = 'If the text does not fit';
$string['overflow_help'] = 'What happens when the text, with its values, is taller than the box.

* **Shrink the font**: the font gets smaller, down to "Smallest font size", until the text fits.
* **Let it overflow**: the text keeps its size and prints past the bottom of the box.

When to use each one:

* A name or course name of varying length, in a box with other elements below it: **Shrink the font**.
* A box at the bottom of the page, or text whose size must match the rest of the certificate: **Let it overflow**.

**Example**: "Shrink the font" with "Smallest font size" 8.';
$string['overflowshrink'] = 'Shrink the font';
$string['overflowvisible'] = 'Let it overflow';
$string['pluginname'] = 'Paragraph';
$string['privacy:metadata'] = 'The paragraph element does not store any personal data.';
$string['text'] = 'Text';
$string['text_help'] = 'The text of the paragraph, in HTML, with variables for the values the certificate prints.

* **Formatting**: &lt;b&gt;, &lt;strong&gt;, &lt;i&gt;, &lt;em&gt;, &lt;u&gt;, &lt;sup&gt;, &lt;sub&gt;, &lt;small&gt;, &lt;span&gt;, &lt;p&gt;, &lt;div&gt;, and &lt;br&gt; for a line break (a line break typed in the text is not one).
* **Titles, lists and tables**: they keep their lines (a title, a list item, a table row) but not their look: no title size, bullets or borders. For a title, set the size and weight in a style.
* **Styles**: the style attribute may set color, font-weight, font-style, text-decoration, text-align, text-transform, line-height (0.5 or more) and a relative font-size from 25% to 500% (120% or 1.2em); anything else, images and links included, is removed.
* **Variables**: {{group:name}}, such as {{user:fullname}}, chosen in "Insert a variable". Each prints the value of the person the certificate is for, whoever or whatever issues it.

**Example**: The school certifies that&lt;br&gt;&lt;b&gt;{{user:fullname}}&lt;/b&gt;&lt;br&gt;completed the course {{field:coursefullname}} on {{field:coursecompletiondate}}.';
$string['textalign'] = 'Line alignment';
$string['textalign_help'] = 'How the lines sit across the width of the box. "Text alignment" decides instead which point of the box "Position X" names.

* **Left**, **Centre** and **Right** align every line to that side.
* **Justified** stretches every line but the last to the full width.

**Example**: "Centre" for the body of a certificate.';
$string['valign'] = 'Vertical alignment';
$string['valign_help'] = 'Where a text shorter than the box sits in its height.

* **Top**: at the top of the box.
* **Middle**: centred in the box.
* **Bottom**: at the bottom of the box.

**Example**: "Middle" for a paragraph between a title and the signatures.';
$string['valignbottom'] = 'Bottom';
$string['valignmiddle'] = 'Middle';
$string['valigntop'] = 'Top';
