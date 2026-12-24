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
 * Provides useful functions related to elements.
 *
 * @package    tool_certificate
 * @copyright  2016 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate;

use certificateelement_paragraph\local\html_sanitiser;

/**
 * Class helper.
 *
 * Provides useful functions related to elements.
 *
 * @package    tool_certificate
 * @copyright  2016 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element_helper {
    /** @var string how TCPDF finds a stylesheet link in an HTML text ({@see \TCPDF::getHtmlDomArray()}) */
    private const TCPDF_LINK_PATTERN = '/<link([^\>]*?)>/is';

    /**
     * @var int the top-left of element
     */
    const CUSTOMCERT_REF_POINT_TOPLEFT = 0;

    /**
     * @var int the top-center of element
     */
    const CUSTOMCERT_REF_POINT_TOPCENTER = 1;

    /**
     * @var int the top-left of element
     */
    const CUSTOMCERT_REF_POINT_TOPRIGHT = 2;

    /**
     * Common behaviour for rendering specified content on the pdf.
     *
     * @param \pdf $pdf the pdf object
     * @param \tool_certificate\element $element the certificate element
     * @param string $content the content to render
     */
    public static function render_content($pdf, $element, $content) {
        [$font, $attr] = self::get_font($element);
        $pdf->setFont($font, $attr, $element->get_fontsize());
        $fontcolour = \TCPDF_COLORS::convertHTMLColorToDec($element->get_colour(), $fontcolour);
        $pdf->SetTextColor($fontcolour['R'], $fontcolour['G'], $fontcolour['B']);

        $x = $element->get_posx();
        $y = $element->get_posy();
        $w = $element->get_width();
        $refpoint = $element->get_refpoint();
        $page = $element->get_page()->to_record();

        $align = 'L';
        if ($refpoint == self::CUSTOMCERT_REF_POINT_TOPRIGHT) {
            $align = 'R';
            $w = $w ?: ($x - $page->leftmargin);
            $x = $x - $w;
        } else if ($refpoint == self::CUSTOMCERT_REF_POINT_TOPCENTER) {
            $align = 'C';
            if (!$w) {
                $w = min($x - $page->leftmargin, $page->width - $page->rightmargin - $x) * 2;
            }
            $x = $x - $w / 2;
        } else {
            if (!$w) {
                $w = max(0, $page->width - $page->rightmargin - $x);
            }
        }
        if ($w) {
            $w += 0.0001;
        }
        $pdf->setCellPaddings(0, 0, 0, 0);
        $html = self::fit_lists($pdf, self::without_fetches((string) $content), (float) $w);
        $pdf->writeHTMLCell($w, 0, $x, $y, $html, 0, 0, false, true, $align);
    }

    /**
     * Removes from an HTML text the tags TCPDF would fetch a file for: images and stylesheets.
     *
     * TCPDF reads what an `<img>` or a stylesheet `<link>` names with the server's own access, by URL (plain cURL, no
     * Moodle proxy or blocked hosts) or by path, so a text a template author writes would reach internal addresses
     * and local files. A certificate text has no file area for an image to come from. Tags are told apart as TCPDF
     * tells them ({@see \TCPDF::getHtmlDomArray()}): the same split and tag-name reading for an image, the same pattern
     * for a stylesheet, repeated until the text no longer changes. A text the patterns cannot read prints nothing.
     *
     * @param string $html the HTML text
     * @return string the text without those tags
     */
    public static function without_fetches(string $html): string {
        // TCPDF's strip_tags() drops a NUL after this filter would have judged the tag around it.
        $html = str_replace("\0", '', $html);
        // Removing a tag joins its neighbours into a new one (`<li<link>nk`): repeat until nothing changes.
        do {
            $before = $html;
            $html = preg_replace(self::TCPDF_LINK_PATTERN, '', $html);
            $parts = $html === null ? false : preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
            if ($parts === false) {
                return '';
            }
            $html = '';
            foreach ($parts as $part) {
                $istag = $part[0] === '<' && substr($part, -1) === '>';
                if ($istag && preg_match('/[\/]?([a-zA-Z0-9]*)/', substr($part, 1, -1), $tag) && strtolower($tag[1]) === 'img') {
                    continue;
                }
                $html .= $part;
            }
        } while ($html !== $before);
        return $html;
    }

    /**
     * Removes from an SVG image every image it embeds that TCPDF would fetch, by URL or by path.
     *
     * TCPDF's SVG reader ({@see \TCPDF::ImageSVG()}) loads an `<image>` from its link with the server's own access.
     * Elements are read as TCPDF reads them ({@see \TCPDF::startSVGElementHandler()}): by the written name without
     * its prefixes, bound or not (`x:image` is an image to TCPDF, a `x:image` element to the DOM), compared here in
     * any case. Only a PNG, JPEG, GIF or WebP written into the file as a base64 `data:` link is kept, judged by what it
     * decodes to, as TCPDF judges the type of what it draws (an SVG would be read as an SVG in its turn). An image
     * that is not well-formed XML is not drawn at all, nor one with a document type: TCPDF's parser expands the
     * entities it declares, which this reading would not have judged.
     *
     * @param string $svg the SVG document
     * @return string|null the SVG without such images, null when it cannot be read
     */
    public static function svg_without_fetches(string $svg): ?string {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || $dom->doctype !== null) {
            return null;
        }
        $elements = iterator_to_array($dom->getElementsByTagName('*'));
        foreach ($elements as $element) {
            $parts = explode(':', $element->nodeName);
            if (strtolower(end($parts)) !== 'image') {
                continue;
            }
            // TCPDF's parser has no namespaces: it reads the attribute literally named `xlink:href`, bound or not, so
            // every attribute whose written name ends in `href` is judged, each by its own value.
            $embedded = false;
            foreach ($element->attributes as $attribute) {
                if (str_ends_with(strtolower($attribute->nodeName), 'href')) {
                    $bitmap = self::svg_embedded_bitmap($attribute->value);
                    $embedded = $bitmap !== null;
                    if (!$embedded) {
                        break;
                    }
                    if ($bitmap !== $attribute->value) {
                        $attribute->value = $bitmap;
                    }
                }
            }
            if (!$embedded && $element->parentNode) {
                $element->parentNode->removeChild($element);
            }
        }
        $result = $dom->saveXML();
        return $result === false ? null : $result;
    }

    /**
     * The link of an SVG image TCPDF draws from the link itself, and draws as a PNG, JPEG or GIF.
     *
     * TCPDF takes a link matching its own `data:` pattern as written data, which it decodes and types by content
     * ({@see \TCPDF::Image()}); any other link is a path or a URL it reads.
     *
     * @param string $link the link, as the attribute holds it
     * @return string|null the link, with a WebP written again as a PNG; null when TCPDF would not draw it from the link
     */
    private static function svg_embedded_bitmap(string $link): ?string {
        if (!preg_match('/^data:image\/[^;]+;base64,/', $link, $prefix)) {
            return null;
        }
        $content = (string) base64_decode(substr($link, strlen($prefix[0])));
        $bitmap = self::printable_bitmap($content);
        if ($bitmap === null || $bitmap === $content) {
            return $bitmap === null ? null : $link;
        }
        return 'data:image/png;base64,' . base64_encode($bitmap);
    }

    /**
     * The bytes of a bitmap as the PDF draws them, judged by the content.
     *
     * A WebP is written again as a PNG, which keeps its transparency (TCPDF would make it a JPEG), where PHP's GD reads
     * WebP; TCPDF throws on one it cannot read.
     *
     * @param string $content the image's bytes
     * @return string|null a PNG, JPEG or GIF; null for anything else
     */
    private static function printable_bitmap(string $content): ?string {
        $size = @getimagesizefromstring($content);
        if ($size !== false && in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)) {
            return $content;
        }
        if ($size === false || $size[2] !== IMAGETYPE_WEBP || !function_exists('imagecreatefromwebp')) {
            return null;
        }
        $image = @imagecreatefromstring($content);
        if (!$image) {
            return null;
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);
        return (string) ob_get_clean() ?: null;
    }

    /**
     * The names of the images of a draft area that a certificate cannot print, although the file manager's types admit
     * them: a compressed SVG, an SVG with a document type, a WebP where PHP does not read it.
     *
     * An image already stored where the draft is saved is left out, so a form that changes something else can be saved.
     *
     * @param int $draftitemid the draft area
     * @param int $contextid the context of the area the draft is saved to
     * @param string $filearea that file area, of this plugin
     * @param int|null $itemid that area's item id, null when there is none yet
     * @return string[]
     */
    public static function get_unprintable_draft_images(
        int $draftitemid,
        int $contextid,
        string $filearea,
        ?int $itemid
    ): array {
        global $USER;
        $fs = get_file_storage();
        $stored = [];
        if ($itemid !== null) {
            foreach ($fs->get_area_files($contextid, 'tool_certificate', $filearea, $itemid, 'id', false) as $file) {
                $stored[$file->get_contenthash()] = true;
            }
        }
        $names = [];
        $drafts = $fs->get_area_files(\context_user::instance($USER->id)->id, 'user', 'draft', $draftitemid, 'filename', false);
        foreach ($drafts as $file) {
            if (!isset($stored[$file->get_contenthash()]) && !self::is_printable_image($file)) {
                $names[] = $file->get_filename();
            }
        }
        return $names;
    }

    /**
     * Whether {@see self::render_image()} draws a stored image.
     *
     * @param \stored_file $file
     * @return bool
     */
    public static function is_printable_image(\stored_file $file): bool {
        $content = $file->get_content();
        return self::printable_bitmap($content) !== null || self::svg_without_fetches($content) !== null;
    }

    /**
     * Keeps the lists of a text where TCPDF can draw them, and writes them as lines elsewhere.
     *
     * TCPDF can add pages for ever, until memory runs out, on a list whose indents leave no room in the box: an
     * ordered list in a narrow box, or deep lists. The box must be two indents wider than the list is deep. TCPDF's
     * indent follows the font size the PDF is set to, so the font is set before this is called. Every element that
     * prints text a user wrote (a text-area field, a profile field) writes it through here.
     *
     * The list code is the paragraph element's, which a site may have uninstalled: without it the text is kept as it is.
     *
     * @param \pdf $pdf the pdf object, with the font the text prints in
     * @param string $html the text
     * @param float $width the width of the box, 0 when the text has no box
     * @return string
     */
    public static function fit_lists(\pdf $pdf, string $html, float $width): string {
        if (!class_exists(html_sanitiser::class)) {
            return $html;
        }
        $depth = html_sanitiser::list_depth($html);
        if ($depth === 0 || $width >= ($depth + 2) * $pdf->GetStringWidth('000000')) {
            return $html;
        }
        return html_sanitiser::lists_to_lines($html);
    }

    /**
     * Common behaviour for rendering specified content on the drag and drop page.
     *
     * @param \tool_certificate\element $element the certificate element
     * @param string $content the content to render
     * @return string the html
     */
    public static function render_html_content($element, $content) {
        [$font, $attr] = self::get_font($element);
        $fontstyle = 'font-family: ' . $font;
        if (strpos($attr, 'B') !== false) {
            $fontstyle .= '; font-weight: bold';
        }
        if (strpos($attr, 'I') !== false) {
            $fontstyle .= '; font-style: italic';
        }

        $style = $fontstyle . '; color: ' . $element->get_colour() . ';';
        if ($element->get_refpoint() == self::CUSTOMCERT_REF_POINT_TOPRIGHT) {
            $style .= ' text-align: right;';
        } else if ($element->get_refpoint() == self::CUSTOMCERT_REF_POINT_TOPCENTER) {
            $style .= ' text-align: center;';
        }
        return \html_writer::div($content, '', ['style' => $style]);
    }

    /**
     * Helper function to render the font elements.
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     */
    public static function render_form_element_font($mform) {
        $mform->addElement('select', 'font', get_string('font', 'tool_certificate'), self::get_fonts());
        $mform->setType('font', PARAM_TEXT);
        $mform->setDefault('font', 'freesans');
        $mform->addHelpButton('font', 'font', 'tool_certificate');
        $group = [];
        $group[] =& $mform->createElement('select', 'fontsize', get_string('fontsize', 'tool_certificate'), self::get_font_sizes());
        $group[] =& $mform->createElement('static', 'fontsizemetric', '', get_string('milimeter', 'tool_certificate'));
        $mform->addElement('group', 'fontsizegroup', get_string('fontsize', 'tool_certificate'), $group, ' ', false);
        $mform->setType('fontsize', PARAM_INT);
        $mform->setDefault('fontsize', 12);
        $mform->addHelpButton('fontsizegroup', 'fontsize', 'tool_certificate');
    }

    /**
     * Helper function to render the colour elements.
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     */
    public static function render_form_element_colour($mform) {
        $mform->addElement('certificate_colourpicker', 'colour', get_string('fontcolour', 'tool_certificate'));
        $mform->setType('colour', PARAM_RAW); // Need to validate that this is a valid colour.
        $mform->setDefault('colour', '#000000');
        $mform->addHelpButton('colour', 'fontcolour', 'tool_certificate');

        $mform->addFormRule(function ($data, $files) {
            return element_helper::validate_form_element_colour($data);
        });
    }

    /**
     * Helper function to render the position elements.
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     */
    public static function render_form_element_position($mform) {
        $group = [];
        $group[] =& $mform->createElement('text', 'posx', get_string('posx', 'tool_certificate'), ['size' => 10]);
        $group[] =& $mform->createElement('static', 'posxmetric', '', get_string('milimeter', 'tool_certificate'));
        $mform->addElement('group', 'posxgroup', get_string('posx', 'tool_certificate'), $group, ' ', false);
        $mform->setType('posx', PARAM_RAW_TRIMMED); // We need to track empty string.
        $mform->addHelpButton('posxgroup', 'posx', 'tool_certificate');
        $mform->setAdvanced('posxgroup');

        $group = [];
        $group[] =& $mform->createElement('text', 'posy', get_string('posy', 'tool_certificate'), ['size' => 10]);
        $group[] =& $mform->createElement('static', 'posymetric', '', get_string('milimeter', 'tool_certificate'));
        $mform->addElement('group', 'posygroup', get_string('posy', 'tool_certificate'), $group, ' ', false);
        $mform->setType('posy', PARAM_INT);
        $mform->addHelpButton('posygroup', 'posy', 'tool_certificate');
        $mform->setAdvanced('posygroup');

        $mform->addFormRule(function ($data, $files) {
            return element_helper::validate_form_element_position($data);
        });
    }

    /**
     * If position was not entered in the form, suggest it automatically
     *
     * @param \stdClass $data
     * @param element $element
     */
    public static function suggest_position(\stdClass $data, element $element) {
        if (!property_exists($data, 'posx')) {
            // Position is not relevant for this element type.
            return;
        }
        if ($element->get_id() || strlen($data->posx)) {
            $data->posx = clean_param($data->posx, PARAM_INT);
            return;
        }

        // Only suggest posx if this element is being created, no posx is specified in the form.
        $refpoint = !empty($data->refpoint) ? $data->refpoint : self::CUSTOMCERT_REF_POINT_TOPLEFT;
        $pagerecord = $element->get_page()->to_record();
        if ($refpoint == self::CUSTOMCERT_REF_POINT_TOPRIGHT) {
            $data->posx = $pagerecord->width - $pagerecord->rightmargin;
        } else if ($refpoint == self::CUSTOMCERT_REF_POINT_TOPCENTER) {
            $data->posx = round(($pagerecord->width - $pagerecord->rightmargin + $pagerecord->leftmargin) / 2);
        } else {
            $data->posx = $pagerecord->leftmargin;
        }
    }

    /**
     * Helper function to render the width element (the width limiter for the text, advanced element)
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     */
    public static function render_form_element_text_width($mform) {
        $group = [];
        $group[] =& $mform->createElement('text', 'width', get_string('elementwidth', 'tool_certificate'), ['size' => 10]);
        $group[] =& $mform->createElement('static', 'widthmetric', '', get_string('milimeter', 'tool_certificate'));
        $mform->addElement('group', 'widthgroup', get_string('elementwidth', 'tool_certificate'), $group, ' ', false);
        $mform->setType('width', PARAM_INT);
        $mform->setDefault('width', 0);
        $mform->addHelpButton('widthgroup', 'elementwidth', 'tool_certificate');
        $mform->setAdvanced('widthgroup');

        $mform->addFormRule(function ($data, $files) {
            $errors = [];
            // Check if width is less than 0.
            if (isset($data['width']) && $data['width'] < 0) {
                $errors['width'] = get_string('invalidelementwidth', 'tool_certificate');
            }
            return $errors;
        });
    }

    /**
     * Helper function to render the width of an element (an image)
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     * @param string $stringcomponent component for the strings:
     *     'width', 'width_help', 'invalidwidth'
     */
    public static function render_form_element_width($mform, $stringcomponent = 'certificateelement_image') {
        $group = [];
        $group[] =& $mform->createElement('text', 'width', get_string('width', $stringcomponent), ['size' => 10]);
        $group[] =& $mform->createElement('static', 'widthmetric', '', get_string('milimeter', 'tool_certificate'));
        $mform->addElement('group', 'widthgroup', get_string('width', $stringcomponent), $group, ' ', false);
        $mform->setType('width', PARAM_INT);
        $mform->setDefault('width', 0);
        $mform->addHelpButton('widthgroup', 'width', $stringcomponent);

        $mform->addFormRule(function ($data, $files) use ($stringcomponent) {
            $errors = [];
            // Check if width is not set, or not numeric or less than 0.
            if (isset($data['width']) && (!is_numeric($data['width']) || $data['width'] < 0)) {
                $errors['width'] = get_string('invalidwidth', $stringcomponent);
            }
            return $errors;
        });
    }

    /**
     * Helper function to render the height of an element (an image)
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     * @param string $stringcomponent component for the strings:
     *     'height', 'height_help', 'invalidheight'
     */
    public static function render_form_element_height($mform, $stringcomponent = 'certificateelement_image') {
        $group = [];
        $group[] =& $mform->createElement('text', 'height', get_string('height', $stringcomponent), ['size' => 10]);
        $group[] =& $mform->createElement('static', 'heightmetric', '', get_string('milimeter', 'tool_certificate'));
        $mform->addElement('group', 'heightgroup', get_string('height', $stringcomponent), $group, ' ', false);
        $mform->setType('height', PARAM_INT);
        $mform->setDefault('height', 0);
        $mform->addHelpButton('heightgroup', 'height', $stringcomponent);

        $mform->addFormRule(function ($data, $files) use ($stringcomponent) {
            $errors = [];
            // Check if height is not set, or not numeric or less than 0.
            if (isset($data['height']) && (!is_numeric($data['height']) || $data['height'] < 0)) {
                $errors['height'] = get_string('invalidheight', $stringcomponent);
            }
            return $errors;
        });
    }

    /**
     * Helper function to render reference point element that also serves as the text alignment
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     */
    public static function render_form_element_refpoint($mform) {
        $refpointoptions = [];
        $refpointoptions[self::CUSTOMCERT_REF_POINT_TOPLEFT] = get_string('alignleft', 'tool_certificate');
        $refpointoptions[self::CUSTOMCERT_REF_POINT_TOPCENTER] = get_string('aligncentre', 'tool_certificate');
        $refpointoptions[self::CUSTOMCERT_REF_POINT_TOPRIGHT] = get_string('alignright', 'tool_certificate');
        $mform->addElement('select', 'refpoint', get_string('alignment', 'tool_certificate'), $refpointoptions);
        $mform->setType('refpoint', PARAM_INT);
        $mform->setDefault('refpoint', self::CUSTOMCERT_REF_POINT_TOPCENTER);
        $mform->addHelpButton('refpoint', 'alignment', 'tool_certificate');
    }

    /**
     * Helper function to performs validation on the colour element.
     *
     * @param array $data the submitted data
     * @return array the validation errors
     */
    public static function validate_form_element_colour($data) {
        $errors = [];
        // Validate the colour.
        if (!self::validate_colour($data['colour'])) {
            $errors['colour'] = get_string('invalidcolour', 'tool_certificate');
        }
        return $errors;
    }

    /**
     * Helper function to performs validation on the position elements.
     *
     * @param array $data the submitted data
     * @return array the validation errors
     */
    public static function validate_form_element_position($data) {
        $errors = [];

        // Check if posx is not set, or not numeric or less than 0.
        if (!empty($data['posx']) && !is_numeric($data['posx'])) {
            $errors['posx'] = get_string('invalidposition', 'tool_certificate', 'X');
        }
        // Check if posy is not set, or not numeric or less than 0.
        if (!empty($data['posy']) && !is_numeric($data['posy'])) {
            $errors['posy'] = get_string('invalidposition', 'tool_certificate', 'Y');
        }

        return $errors;
    }

    /**
     * Returns the font used for this element.
     *
     * @param \tool_certificate\element $element the certificate element
     * @return array the font and font attributes
     */
    public static function get_font($element) {
        // Variable for the font.
        $font = $element->get_font();
        // Get the last two characters of the font name.
        $fontlength = strlen($font);
        $lastchar = $font[$fontlength - 1];
        $secondlastchar = $font[$fontlength - 2];
        // The attributes of the font.
        $attr = '';
        // Check if the last character is 'i'.
        if ($lastchar == 'i') {
            // Remove the 'i' from the font name.
            $font = substr($font, 0, -1);
            // Check if the second last char is b.
            if ($secondlastchar == 'b') {
                // Remove the 'b' from the font name.
                $font = substr($font, 0, -1);
                $attr .= 'B';
            }
            $attr .= 'I';
        } else if ($lastchar == 'b') {
            // Remove the 'b' from the font name.
            $font = substr($font, 0, -1);
            $attr .= 'B';
        }
        return [$font, $attr];
    }

    /**
     * Validates the colour selected.
     *
     * @param string $colour
     * @return bool returns true if the colour is valid, false otherwise
     */
    public static function validate_colour($colour) {
        // List of valid HTML colour names.
        $colournames = [
            'aliceblue', 'antiquewhite', 'aqua', 'aquamarine', 'azure',
            'beige', 'bisque', 'black', 'blanchedalmond', 'blue',
            'blueviolet', 'brown', 'burlywood', 'cadetblue', 'chartreuse',
            'chocolate', 'coral', 'cornflowerblue', 'cornsilk', 'crimson',
            'cyan', 'darkblue', 'darkcyan', 'darkgoldenrod', 'darkgray',
            'darkgrey', 'darkgreen', 'darkkhaki', 'darkmagenta',
            'darkolivegreen', 'darkorange', 'darkorchid', 'darkred',
            'darksalmon', 'darkseagreen', 'darkslateblue', 'darkslategray',
            'darkslategrey', 'darkturquoise', 'darkviolet', 'deeppink',
            'deepskyblue', 'dimgray', 'dimgrey', 'dodgerblue', 'firebrick',
            'floralwhite', 'forestgreen', 'fuchsia', 'gainsboro',
            'ghostwhite', 'gold', 'goldenrod', 'gray', 'grey', 'green',
            'greenyellow', 'honeydew', 'hotpink', 'indianred', 'indigo',
            'ivory', 'khaki', 'lavender', 'lavenderblush', 'lawngreen',
            'lemonchiffon', 'lightblue', 'lightcoral', 'lightcyan',
            'lightgoldenrodyellow', 'lightgray', 'lightgrey', 'lightgreen',
            'lightpink', 'lightsalmon', 'lightseagreen', 'lightskyblue',
            'lightslategray', 'lightslategrey', 'lightsteelblue', 'lightyellow',
            'lime', 'limegreen', 'linen', 'magenta', 'maroon',
            'mediumaquamarine', 'mediumblue', 'mediumorchid', 'mediumpurple',
            'mediumseagreen', 'mediumslateblue', 'mediumspringgreen',
            'mediumturquoise', 'mediumvioletred', 'midnightblue', 'mintcream',
            'mistyrose', 'moccasin', 'navajowhite', 'navy', 'oldlace', 'olive',
            'olivedrab', 'orange', 'orangered', 'orchid', 'palegoldenrod',
            'palegreen', 'paleturquoise', 'palevioletred', 'papayawhip',
            'peachpuff', 'peru', 'pink', 'plum', 'powderblue', 'purple', 'red',
            'rosybrown', 'royalblue', 'saddlebrown', 'salmon', 'sandybrown',
            'seagreen', 'seashell', 'sienna', 'silver', 'skyblue', 'slateblue',
            'slategray', 'slategrey', 'snow', 'springgreen', 'steelblue', 'tan',
            'teal', 'thistle', 'tomato', 'turquoise', 'violet', 'wheat', 'white',
            'whitesmoke', 'yellow', 'yellowgreen',
        ];

        if (preg_match('/^#?([[:xdigit:]]{3}){1,2}$/', $colour)) {
            return true;
        } else if (in_array(strtolower($colour), $colournames)) {
            return true;
        }

        return false;
    }

    /**
     * Helper function that returns the sequence on a specified certificate page for a
     * newly created element.
     *
     * @param int $pageid the id of the page we are adding this element to
     * @return int the element number
     */
    public static function get_element_sequence($pageid) {
        global $DB;

        // Set the sequence of the element we are creating.
        $sequence = 1;
        // Check if there already elements that exist, if so, overwrite value.
        $sql = "SELECT MAX(sequence) as maxsequence
                  FROM {tool_certificate_elements}
                 WHERE pageid = :id";
        // Get the current max sequence on this page and add 1 to get the new sequence.
        if ($maxseq = $DB->get_record_sql($sql, ['id' => $pageid])) {
            $sequence = $maxseq->maxsequence + 1;
        }

        return $sequence;
    }

    /**
     * Return the list of possible elements to add.
     *
     * @return array the list of element types that can be used.
     */
    public static function get_available_element_types() {
        global $CFG;

        // Array to store the element types.
        $options = [];

        $plugins = self::get_enabled_plugins();

        // Loop through the enabled plugins.
        foreach ($plugins as $plugin) {
            /** @var element $classname */
            $classname = '\\certificateelement_' . $plugin . '\\element';
            // Ensure the necessary class exists.
            if (class_exists($classname) && is_subclass_of($classname, element::class)) {
                // Additionally, check if the user is allowed to add the element at all.
                if ($classname::can_add()) {
                    $options[$plugin] = $classname::get_element_type_name();
                }
            }
        }

        return $options;
    }

    /**
     * Get the list of element plugins enabled on site level.
     * @return array  The list of enabled plugins
     */
    public static function get_enabled_plugins() {
        global $DB;

        // Get all available plugins.
        $manager = new plugin_manager();
        $plugins = $manager->get_sorted_plugins_list();
        if (!$plugins) {
            return [];
        }

        // Check they are enabled using get_config (which is cached and hopefully fast).
        $enabled = [];
        foreach ($plugins as $plugin) {
            $disabled = get_config('certificateelement_' . $plugin, 'disabled');
            if (empty($disabled)) {
                $enabled[$plugin] = $plugin;
            }
        }
        return $enabled;
    }

    /**
     * Return the list of possible fonts to use.
     */
    private static function get_fonts() {
        global $CFG;

        require_once($CFG->libdir . '/pdflib.php');

        $arrfonts = [];
        $pdf = new \pdf();
        $fontfamilies = $pdf->get_font_families();
        foreach ($fontfamilies as $fontfamily => $fontstyles) {
            foreach ($fontstyles as $fontstyle) {
                $fontstyle = strtolower($fontstyle);
                if ($fontstyle == 'r') {
                    $filenamewoextension = $fontfamily;
                } else {
                    $filenamewoextension = $fontfamily . $fontstyle;
                }
                $fullpath = \TCPDF_FONTS::_getfontpath() . $filenamewoextension;
                // Set the name of the font to null, the include next should then set this
                // value, if it is not set then the file does not include the necessary data.
                $name = null;
                // Some files include a display name, the include next should then set this
                // value if it is present, if not then $name is used to create the display name.
                $displayname = null;
                // Some of the TCPDF files include files that are not present, so we have to
                // suppress warnings, this is the TCPDF libraries fault, grrr.
                @include($fullpath . '.php');
                // If no $name variable in file, skip it.
                if (is_null($name)) {
                    continue;
                }
                // Check if there is no display name to use.
                if (is_null($displayname)) {
                    // Format the font name, so "FontName-Style" becomes "Font Name - Style".
                    $displayname = preg_replace("/([a-z])([A-Z])/", "$1 $2", $name);
                    $displayname = preg_replace("/([a-zA-Z])-([a-zA-Z])/", "$1 - $2", $displayname);
                }

                $arrfonts[$filenamewoextension] = $displayname;
            }
        }
        ksort($arrfonts);

        return $arrfonts;
    }

    /**
     * Return the list of possible font sizes to use.
     */
    private static function get_font_sizes() {
        // Array to store the sizes.
        $sizes = [];

        for ($i = 1; $i <= 200; $i++) {
            $sizes[$i] = $i;
        }

        return $sizes;
    }

    /**
     * Helps to render an image element and calculate width and height
     *
     * @param string $url
     * @param array $imageinfo array with 'width' and 'height' attributes for width and height of image in px
     * @param float $width display width in mm, 0 for automatic
     * @param float $height display height in mm, 0 for automatic
     * @param string $alt image alt text
     * @return string
     */
    public static function render_image_html(string $url, array $imageinfo, float $width, float $height, string $alt) {
        if (!$width && !$height) {
            // Width and height are not set, convert px to mm.
            // 1 px = 1/96 inch = 0.264583 mm .
            $width = (float)$imageinfo['width'] * 0.264583;
            $height = (float)$imageinfo['height'] * 0.264583;
        } else if (!$width || !$height) {
            $whratio = (float)$imageinfo['width'] / (float)$imageinfo['height'];
            $width = $width ?: $height * $whratio;
            $height = $height ?: $width / $whratio;
        }

        return \html_writer::img($url, $alt, ['data-width' => $width, 'data-height' => $height]);
    }
    /**
     * Calculates image size in mm
     *
     * @param \stored_file|string $file
     * @param array $fileinfo necessary for string files - must contain actual image width and height in pixels,
     *     ignored for stored_file instances (will be taken from the file itself)
     * @param int $width user specified width, in mm
     * @param int $height user specified height, in mm
     */
    public static function calculate_image_size($file, array $fileinfo, $width, $height) {
        $rv = ['width' => $width, 'height' => $height];
        if (!$file || ($width && $height)) {
            return $rv;
        }

        if ($file instanceof \stored_file) {
            $fileinfo = $file->get_imageinfo();
        }

        if (!$width && !$height) {
            // Width and height are not set, convert px to mm.
            // 1 px = 1/96 inch = 0.264583 mm .
            $rv['width'] = (float)$fileinfo['width'] * 0.264583;
            $rv['height'] = (float)$fileinfo['height'] * 0.264583;
        } else {
            $whratio = (float)$fileinfo['width'] / (float)$fileinfo['height'];
            $rv['width'] = $width ?: $height * $whratio;
            $rv['height'] = $height ?: $width / $whratio;
        }

        return $rv;
    }

    /**
     * Helps to render an image element in PDF
     *
     * @param \pdf $pdf
     * @param element $element
     * @param \stored_file|string $file
     * @param array $fileinfo necessary for string files - must contain actual image width and height in pixels,
     *     ignored for stored_file instances (will be taken from the file itself)
     * @param int $width user specified width, in mm
     * @param int $height user specified height, in mm
     */
    public static function render_image(\pdf $pdf, element $element, $file, array $fileinfo, $width, $height) {
        [$width, $height] = array_values(self::calculate_image_size($file, $fileinfo, $width, $height));

        if (!($file instanceof \stored_file)) {
            // A path the code itself names (the default user picture), never a stored file.
            $pdf->Image($file, $element->get_posx(), $element->get_posy(), $width, $height);
            return;
        }

        // The type comes from the bytes: core derives a stored file's mimetype from its name, and TCPDF decides from
        // the content, so a name cannot choose the branch (an SVG named `.png` would reach TCPDF's SVG reader, which
        // may fetch what the SVG names).
        $content = $file->get_content();
        $bitmap = self::printable_bitmap($content);
        if ($bitmap !== null) {
            // To pass an image as a data string, the PDF library requires the string to be prefixed with '@'.
            $pdf->Image('@' . $bitmap, $element->get_posx(), $element->get_posy(), $width, $height);
            return;
        }
        // Anything else is read as an SVG, or not drawn: what is not well-formed XML gives null.
        $svg = self::svg_without_fetches($content);
        if ($svg !== null) {
            $pdf->ImageSVG('@' . $svg, $element->get_posx(), $element->get_posy(), $width, $height);
        }
    }

    /**
     * Return the list of possible shared images to use.
     *
     * @return array the list of images that can be used
     */
    public static function get_shared_images_list() {
        // Create file storage object.
        $fs = get_file_storage();

        // The array used to store the images.
        $arrfiles = [];
        if (
            $files = get_file_storage()->get_area_files(
                \context_system::instance()->id,
                'tool_certificate',
                'image',
                false,
                'filename',
                false
            )
        ) {
            foreach ($files as $hash => $file) {
                $arrfiles[$file->get_id()] = $file->get_filename();
            }
        }

        if (count($arrfiles)) {
            \core_collator::asort($arrfiles);
            $arrfiles = ['0' => get_string('noimage', 'tool_certificate')] + $arrfiles;
        }

        return $arrfiles;
    }

    /**
     * The shared image a request names by its file id, or null when the id names any other file.
     *
     * The element forms offer only the shared images ({@see self::render_shared_image_picker_element()}), but the
     * elements' saves take the id from whoever calls them, and an element reads back whatever file it references.
     *
     * @param int $fileid the file id
     * @return \stored_file|null
     */
    public static function get_shared_image(int $fileid): ?\stored_file {
        return self::only_if_shared_image(get_file_storage()->get_file_by_id($fileid) ?: null);
    }

    /**
     * The shared image stored coordinates name, or null when they name any other file.
     *
     * An element row saved before its save checked the file, or copied from one, can hold any coordinates, so the
     * reader asks again what the save asks ({@see self::get_shared_image()}).
     *
     * @param string|int|null $contextid the stored context id
     * @param string|null $filearea the stored file area
     * @param string|int|null $itemid the stored item id
     * @param string|null $filepath the stored file path
     * @param string|null $filename the stored file name
     * @return \stored_file|null
     */
    public static function get_shared_image_at($contextid, $filearea, $itemid, $filepath, $filename): ?\stored_file {
        foreach ([$contextid, $filearea, $itemid, $filepath, $filename] as $coordinate) {
            if (!is_scalar($coordinate)) {
                return null;
            }
        }
        $file = get_file_storage()->get_file(
            (int) $contextid,
            'tool_certificate',
            (string) $filearea,
            (int) $itemid,
            (string) $filepath,
            (string) $filename
        );
        return self::only_if_shared_image($file ?: null);
    }

    /**
     * The file when it is a shared image (system context, `tool_certificate`, `image`), else null.
     *
     * @param \stored_file|null $file the file
     * @return \stored_file|null
     */
    private static function only_if_shared_image(?\stored_file $file): ?\stored_file {
        if (
            !$file || $file->is_directory()
            || (int) $file->get_contextid() !== (int) \context_system::instance()->id
            || $file->get_component() !== 'tool_certificate'
            || $file->get_filearea() !== 'image'
        ) {
            return null;
        }
        return $file;
    }

    /**
     * Helper function to render the width element (the width limiter for the text, advanced element)
     *
     * @param \MoodleQuickForm $mform the edit_form instance.
     * @return bool whether the element was added (it would not be added if there are no shared images)
     */
    public static function render_shared_image_picker_element($mform) {
        $arrfiles = [];
        if (
            $files = get_file_storage()->get_area_files(
                \context_system::instance()->id,
                'tool_certificate',
                'image',
                false,
                'filename',
                false
            )
        ) {
            foreach ($files as $hash => $file) {
                $arrfiles[$file->get_id()] = $file->get_filename();
            }
        }

        if (!$arrfiles) {
            return false;
        }

        \core_collator::asort($arrfiles);
        $arrfiles = ['0' => get_string('noimage', 'tool_certificate')] + $arrfiles;
        $mform->addElement('select', 'fileid', get_string('selectsharedimage', 'certificateelement_image'), $arrfiles);
        return true;
    }

    /**
     * Returns the date formats a certificate offers, each mapped to an example.
     *
     * One list for the date element and for every date a certificate text prints as a variable.
     *
     * @return array format name => the same example date in that format
     */
    public static function get_date_formats(): array {
        // Hard-code date so users can see the difference between short dates with and without the leading zero.
        // Eg. 06/07/18 vs 6/07/18.
        $date = 1530849658;

        $dateformats = [];

        $strdateformats = [
            'strftimedate',
            'strftimedatefullshort',
            'strftimedatefullshortwleadingzero',
            'strftimedateshort',
            'strftimedaydate',
            'strftimedayshort',
            'strftimemonthyear',
        ];

        foreach ($strdateformats as $strdateformat) {
            $dateformats[$strdateformat] = self::format_date($date, $strdateformat);
        }

        return $dateformats;
    }

    /**
     * Returns a date in one of the formats of {@see self::get_date_formats()}, in the site's time zone: a
     * certificate reads the same whoever generates its file, the learner, a teacher or cron.
     *
     * @param int $date the timestamp
     * @param string $dateformat the format name; any other value prints `strftimedate`
     * @return string
     */
    public static function format_date(int $date, string $dateformat): string {
        $timezone = \core_date::get_server_timezone();
        if ($dateformat == 'strftimedatefullshortwleadingzero') {
            $certificatedate = userdate($date, get_string('strftimedatefullshort', 'langconfig'), $timezone, false);
        } else if (get_string_manager()->string_exists($dateformat, 'langconfig')) {
            $certificatedate = userdate($date, get_string($dateformat, 'langconfig'), $timezone);
        } else {
            $certificatedate = userdate($date, get_string('strftimedate', 'langconfig'), $timezone);
        }
        return $certificatedate;
    }

    /**
     * Filters that are allowed to apply when generating PDFs
     *
     * @return array
     */
    public static function get_allowed_filters(): array {
        $value = get_config('tool_certificate', 'allowfilters') ?? '';
        return array_filter(preg_split('/\s*,\s*/', trim($value)));
    }

    /**
     * Context of certificate issue
     *
     * @param int $courseid
     * @return \context
     */
    protected static function get_issue_context(int $courseid): \context {
        $context = \context_system::instance();
        // If the issue was generated in a course, use course context instead.
        if ($courseid) {
            $context = \context_course::instance($courseid, IGNORE_MISSING) ?: $context;
        }
        return $context;
    }

    /**
     * Similar to {@see format_text()} but applies only allowed filters (if enabled)
     *
     * @param string $text
     * @param int $courseid
     * @return string
     */
    public static function format_text(string $text, int $courseid = 0) {
        global $PAGE;
        $context = self::get_issue_context($courseid);
        $text = format_text($text, FORMAT_HTML, ['context' => $context, 'filter' => false]);
        if ($allowedfilters = self::get_allowed_filters()) {
            $skippedfilters = array_diff(array_values(filter_get_globally_enabled()), $allowedfilters);
            $filtermanager = \filter_manager::instance();
            $filtermanager->setup_page_for_filters($PAGE, $context); // Setup global stuff filters may have.
            $filteroptions = ['originalformat' => FORMAT_HTML, 'noclean' => false];
            return $filtermanager->filter_text($text, $context, $filteroptions, $skippedfilters);
        }
        return $text;
    }
}
