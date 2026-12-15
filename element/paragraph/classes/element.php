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

namespace certificateelement_paragraph;

use certificateelement_paragraph\local\html_sanitiser;
use tool_certificate\customfield\issue_handler;
use tool_certificate\element_helper;
use tool_certificate\local\variables;

/**
 * A paragraph of formatted text in a box, with the values of other elements in it as variables.
 *
 * The text is HTML limited to {@see html_sanitiser}'s tags and styles, with variables such as
 * `{{user:fullname}}` ({@see \tool_certificate\local\variables}). Each value is read for the user and
 * the issue the certificate is generated for, never for the person or the cron generating it, which is
 * what a filter would read. The box has a width and a height; a text that does not fit either shrinks
 * its font or overflows, by the element's setting.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends \tool_certificate\element {
    /** @var string[] horizontal alignments, as TCPDF names them */
    public const TEXT_ALIGNMENTS = ['L', 'C', 'R', 'J'];

    /** @var array vertical alignments, mapped to the CSS of the editor's box */
    public const VERTICAL_ALIGNMENTS = ['T' => 'flex-start', 'M' => 'center', 'B' => 'flex-end'];

    /** @var string shrink the font until the text fits the box */
    public const OVERFLOW_SHRINK = 'shrink';

    /** @var string print the text at its size, past the box when it is longer */
    public const OVERFLOW_VISIBLE = 'overflow';

    /** @var int the longest text, in characters */
    public const MAX_TEXT_LENGTH = 10000;

    /** @var float the smallest line height, as a multiple of the font size */
    public const MIN_LINE_HEIGHT = 0.8;

    /** @var float the largest line height, as a multiple of the font size */
    public const MAX_LINE_HEIGHT = 3.0;

    /** @var int the smallest font size the text may shrink to, in points */
    public const MIN_FONT_SIZE = 4;

    /** @var float how finely the font shrinks, in points */
    private const FIT_STEP = 0.25;

    /** @var array the settings of a new element */
    private const DEFAULTS = [
        'text' => '',
        'height' => 40,
        'textalign' => 'L',
        'valign' => 'T',
        'lineheight' => 1.25,
        'overflow' => self::OVERFLOW_SHRINK,
        'minfontsize' => 6,
    ];

    /** @var int the width of a new element, in millimetres */
    private const DEFAULT_WIDTH = 160;

    /**
     * Adds the element's fields to the edit form.
     *
     * @param \MoodleQuickForm $mform the edit_form instance
     */
    public function render_form_elements($mform) {
        $component = 'certificateelement_paragraph';

        $mform->addElement('textarea', 'text', get_string('text', $component), ['rows' => 8, 'cols' => 60]);
        $mform->setType('text', PARAM_RAW);
        $mform->addRule('text', null, 'required', null, 'client');
        $mform->addHelpButton('text', 'text', $component);

        $mform->addElement(
            'selectgroups',
            'insertvariable',
            get_string('insertvariable', $component),
            // An empty first choice of its own: core's template of this element drops its "Choose..." option, and a
            // select whose first variable is already chosen sends no change when that variable is picked.
            ['' => ['' => get_string('choosedots')]] + variables::get_options(self::offered_variables())
        );
        $mform->setType('insertvariable', PARAM_RAW);
        $mform->addHelpButton('insertvariable', 'insertvariable', $component);

        element_helper::render_form_element_font($mform);
        element_helper::render_form_element_colour($mform);

        $alignments = [
            'L' => get_string('alignleft', 'tool_certificate'),
            'C' => get_string('aligncentre', 'tool_certificate'),
            'R' => get_string('alignright', 'tool_certificate'),
            'J' => get_string('alignjustify', $component),
        ];
        $mform->addElement('select', 'textalign', get_string('textalign', $component), $alignments);
        $mform->setDefault('textalign', self::DEFAULTS['textalign']);
        $mform->addHelpButton('textalign', 'textalign', $component);

        $valignments = [
            'T' => get_string('valigntop', $component),
            'M' => get_string('valignmiddle', $component),
            'B' => get_string('valignbottom', $component),
        ];
        $mform->addElement('select', 'valign', get_string('valign', $component), $valignments);
        $mform->setDefault('valign', self::DEFAULTS['valign']);
        $mform->addHelpButton('valign', 'valign', $component);

        $mform->addElement('text', 'lineheight', get_string('lineheight', $component), ['size' => 5]);
        $mform->setType('lineheight', PARAM_FLOAT);
        $mform->setDefault('lineheight', self::DEFAULTS['lineheight']);
        $mform->addHelpButton('lineheight', 'lineheight', $component);

        $overflows = [
            self::OVERFLOW_SHRINK => get_string('overflowshrink', $component),
            self::OVERFLOW_VISIBLE => get_string('overflowvisible', $component),
        ];
        $mform->addElement('select', 'overflow', get_string('overflow', $component), $overflows);
        $mform->setDefault('overflow', self::DEFAULTS['overflow']);
        $mform->addHelpButton('overflow', 'overflow', $component);

        $mform->addElement('text', 'minfontsize', get_string('minfontsize', $component), ['size' => 5]);
        $mform->setType('minfontsize', PARAM_INT);
        $mform->setDefault('minfontsize', self::DEFAULTS['minfontsize']);
        $mform->addHelpButton('minfontsize', 'minfontsize', $component);
        $mform->hideIf('minfontsize', 'overflow', 'neq', self::OVERFLOW_SHRINK);

        element_helper::render_form_element_refpoint($mform);
        element_helper::render_form_element_position($mform);

        foreach (['width' => self::DEFAULT_WIDTH, 'height' => self::DEFAULTS['height']] as $name => $default) {
            $group = [];
            $group[] = $mform->createElement('text', $name, get_string('box' . $name, $component), ['size' => 10]);
            $group[] = $mform->createElement('static', $name . 'metric', '', get_string('milimeter', 'tool_certificate'));
            $mform->addElement('group', $name . 'group', get_string('box' . $name, $component), $group, ' ', false);
            $mform->setType($name, PARAM_INT);
            $mform->setDefault($name, $default);
            $mform->addHelpButton($name . 'group', 'box' . $name, $component);
        }
    }

    /**
     * Loads the module that inserts a variable into the text.
     *
     * Called here and not with the fields: a dynamic form is built before core starts collecting the
     * page's JavaScript, and this method runs when it is rendered. After a refused submission core has
     * already run it, so the module listens on the document and serves every form of the page.
     *
     * @param \MoodleQuickForm $mform the edit form
     * @return void
     */
    public function definition_after_data($mform) {
        global $PAGE;
        $PAGE->requires->js_call_amd('certificateelement_paragraph/insert_variable', 'init');
    }

    /**
     * Checks the submitted values.
     *
     * @param array $data the submitted data
     * @param array $files the submitted files
     * @return array the validation errors
     */
    public function validate_form_elements($data, $files) {
        $component = 'certificateelement_paragraph';
        $errors = [];

        $text = (string) ($data['text'] ?? '');
        if (\core_text::strlen($text) > self::MAX_TEXT_LENGTH) {
            $errors['text'] = get_string('errortextlength', $component, self::MAX_TEXT_LENGTH);
        } else if ($invalid = self::find_invalid_variables($text)) {
            $errors['text'] = get_string('errorvariables', $component, s(implode(', ', $invalid)));
        }

        $page = $this->get_page()->to_record();
        foreach (['width' => (int) $page->width, 'height' => (int) $page->height] as $name => $max) {
            $value = $data[$name] ?? null;
            if (!is_numeric($value) || (int) $value < 1 || (int) $value > $max) {
                $errors[$name . 'group'] = get_string('errorbox' . $name, $component, $max);
            }
        }

        $lineheight = $data['lineheight'] ?? null;
        if (!is_numeric($lineheight) || $lineheight < self::MIN_LINE_HEIGHT || $lineheight > self::MAX_LINE_HEIGHT) {
            $errors['lineheight'] = get_string('errorlineheight', $component, (object) [
                'min' => self::MIN_LINE_HEIGHT,
                'max' => self::MAX_LINE_HEIGHT,
            ]);
        }

        if (($data['overflow'] ?? '') === self::OVERFLOW_SHRINK) {
            $minfontsize = $data['minfontsize'] ?? null;
            $fontsize = (int) ($data['fontsize'] ?? 0);
            if (!is_numeric($minfontsize) || (int) $minfontsize < self::MIN_FONT_SIZE || (int) $minfontsize > $fontsize) {
                $errors['minfontsize'] = get_string('errorminfontsize', $component, (object) [
                    'min' => self::MIN_FONT_SIZE,
                    'max' => $fontsize,
                ]);
            }
        }

        return $errors;
    }

    /**
     * The variables an author may write, those of issue fields no certificate has stored yet included.
     *
     * The components that store data with an issue create their fields when they first issue, so a new site, or
     * a new course custom field, would declare no `field:` variable for them. The fields are created here first,
     * as the dynamic fields element does for its own list.
     *
     * @return \tool_certificate\local\variable[] the variables, keyed by key
     */
    private static function offered_variables(): array {
        issue_handler::create()->create_custom_fields_if_not_exist();
        return variables::get_all();
    }

    /**
     * Lists what a text writes between double braces that may not be saved.
     *
     * The text is read twice. As stored, so a variable broken by markup the cleaning removes is reported
     * instead of printing something else. And as printed without filters, every language of a multilingual
     * text included, since character references, a comment or a tag the cleaning removes keep braces apart
     * in what is stored and not in what prints. The printed text is judged only once the stored one passes,
     * so one mistake is not listed twice in two spellings.
     *
     * @param string $text the text
     * @return string[] the invalid ones, without duplicates
     */
    private static function find_invalid_variables(string $text): array {
        $variables = self::offered_variables();
        return variables::find_invalid($text, $variables)
            ?: variables::find_invalid(self::unfiltered_html($text), $variables);
    }

    /**
     * The text as it prints before any filter runs: where its variables are read from.
     *
     * The same steps as {@see self::get_html()}, with every filter off. certificateelement_enrolapply reads a
     * paragraph this way too.
     *
     * @param string $text the text
     * @return string the HTML
     */
    private static function unfiltered_html(string $text): string {
        $options = ['context' => \context_system::instance(), 'filter' => false];
        return html_sanitiser::clean(format_text($text, FORMAT_HTML, $options));
    }

    /**
     * Stores the submitted values: the box's width in its column, everything else in the data.
     *
     * @param \stdClass $data the form data or partial data to be updated (i.e. name, posx, etc.)
     */
    public function save_form_data(\stdClass $data) {
        $data->data = json_encode(self::normalise_settings([
            'text' => $data->text ?? '',
            'height' => $data->height ?? null,
            'textalign' => $data->textalign ?? null,
            'valign' => $data->valign ?? null,
            'lineheight' => $data->lineheight ?? null,
            'overflow' => $data->overflow ?? null,
            'minfontsize' => $data->minfontsize ?? null,
        ]));
        parent::save_form_data($data);
    }

    /**
     * Prepares the stored values for the edit form.
     *
     * @return \stdClass|array
     */
    public function prepare_data_for_form() {
        $record = parent::prepare_data_for_form();
        foreach ($this->get_settings() as $name => $value) {
            $record->$name = $value;
        }
        return $record;
    }

    /**
     * Returns the element's settings, each within its bounds and with its default when missing.
     *
     * @return array the keys of {@see self::DEFAULTS}
     */
    public function get_settings(): array {
        $data = json_decode((string) $this->get_data(), true);
        return self::normalise_settings(is_array($data) ? $data : []);
    }

    /**
     * Bounds every setting, so a value stored by any path prints within the element's rules.
     *
     * @param array $data the settings as given
     * @return array the keys of {@see self::DEFAULTS}, each of its type and within its bounds
     */
    protected static function normalise_settings(array $data): array {
        $settings = self::DEFAULTS;
        if (isset($data['text']) && is_string($data['text'])) {
            $settings['text'] = $data['text'];
        }
        if (isset($data['height']) && is_numeric($data['height'])) {
            $settings['height'] = max(1, (int) $data['height']);
        }
        if (in_array($data['textalign'] ?? null, self::TEXT_ALIGNMENTS, true)) {
            $settings['textalign'] = $data['textalign'];
        }
        if (isset(self::VERTICAL_ALIGNMENTS[$data['valign'] ?? ''])) {
            $settings['valign'] = $data['valign'];
        }
        if (isset($data['lineheight']) && is_numeric($data['lineheight'])) {
            $settings['lineheight'] = min(self::MAX_LINE_HEIGHT, max(self::MIN_LINE_HEIGHT, (float) $data['lineheight']));
        }
        if (in_array($data['overflow'] ?? null, [self::OVERFLOW_SHRINK, self::OVERFLOW_VISIBLE], true)) {
            $settings['overflow'] = $data['overflow'];
        }
        if (isset($data['minfontsize']) && is_numeric($data['minfontsize'])) {
            $settings['minfontsize'] = max(self::MIN_FONT_SIZE, (int) $data['minfontsize']);
        }
        return $settings;
    }

    /**
     * Builds the HTML of the text for a user and an issue.
     *
     * In this order: the allowed filters run on the author's text (as for the text element), the result
     * is reduced to the allowed tags and styles, and only then the values are put in, escaped, so no value
     * can add markup. The exception is a value written as formatted text (a text-area field): its own HTML is
     * reduced to the same allowlist, without font sizes, and put in as it is.
     *
     * Only a variable the text also writes with the filters off gets a value: a filter may remove markup and
     * so join braces that the form saw apart, which would print a variable its author may not choose.
     *
     * @param \stdClass $user the user the certificate is for
     * @param \stdClass|null $issue the issue, or null in a preview
     * @param bool $preview whether this is a preview
     * @return string the HTML
     */
    public function get_html(\stdClass $user, ?\stdClass $issue, bool $preview): string {
        $courseid = (int) ($issue->courseid ?? 0);
        $text = $this->get_settings()['text'];
        $html = html_sanitiser::clean(element_helper::format_text($text, $courseid));
        preg_match_all(variables::TOKEN_PATTERN, self::unfiltered_html($text), $written);
        $variables = array_intersect_key(variables::get_all(), array_flip($written[1] ?? []));
        // A value prints inside the text's own formatting, so it brings no font size of its own.
        $cleaner = fn(string $value): string => html_sanitiser::clean($value, false);
        // Cleaned again as a whole: a value put inside a cell or a list must obey the rules of the place it fell in.
        return html_sanitiser::clean(variables::replace($html, $variables, $user, $issue, $preview, $cleaner));
    }

    /**
     * Prints the element on the PDF.
     *
     * @param \pdf $pdf the pdf object
     * @param bool $preview true if it is a preview, false otherwise
     * @param \stdClass $user the user we are rendering this for
     * @param \stdClass $issue the issue we are rendering
     */
    public function render($pdf, $preview, $user, $issue) {
        $html = $this->get_html($user, $preview ? null : $issue, (bool) $preview);
        if (trim($html) === '') {
            return;
        }
        $settings = $this->get_settings();
        [$font, $attr] = element_helper::get_font($this);
        $colour = \TCPDF_COLORS::convertHTMLColorToDec($this->get_colour(), $colour);
        $pdf->SetTextColor($colour['R'], $colour['G'], $colour['B']);

        $ratio = $pdf->getCellHeightRatio();
        $pdf->setCellHeightRatio($settings['lineheight']);
        $pdf->setCellPaddings(0, 0, 0, 0);

        $layout = $this->get_layout($pdf, $html, $font, $attr);
        $pdf->setFont($font, $attr, $layout['fontsize']);
        $pdf->writeHTMLCell(
            $layout['width'],
            0,
            $layout['x'],
            $layout['y'],
            self::fit_lists($pdf, $html, $layout['width']),
            0,
            0,
            false,
            true,
            $settings['textalign'],
            true
        );

        $pdf->setCellHeightRatio($ratio);
    }

    /**
     * Decides where and at which font size the text prints.
     *
     * The caller has set the line height and paddings it prints with. Nothing is printed: the PDF keeps its
     * content, and its font is left at the last size measured.
     *
     * @param \pdf $pdf the pdf object, on the element's page
     * @param string $html the text
     * @param string $font the font family
     * @param string $attr the font style
     * @return array ['fontsize' => float, 'height' => float (mm the text takes), 'x' => float, 'y' => float,
     *     'width' => float]
     */
    public function get_layout(\pdf $pdf, string $html, string $font, string $attr): array {
        $settings = $this->get_settings();
        $width = (float) max(1, (int) $this->get_width() ?: self::DEFAULT_WIDTH);
        $box = (float) $settings['height'];
        $x = (float) $this->get_posx();
        $y = (float) $this->get_posy();
        if ($this->get_refpoint() == element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT) {
            $x -= $width;
        } else if ($this->get_refpoint() == element_helper::CUSTOMCERT_REF_POINT_TOPCENTER) {
            $x -= $width / 2;
        }

        $measure = function (float $size) use ($pdf, $html, $font, $attr, $x, $y, $width, $settings): float {
            $pdf->setFont($font, $attr, $size);
            return self::measure($pdf, $html, $x, $y, $width, $settings['textalign']);
        };

        $fontsize = (float) $this->get_fontsize();
        $height = $measure($fontsize);
        if ($settings['overflow'] === self::OVERFLOW_SHRINK && $height > $box) {
            // The largest size that fits, between the smallest allowed and the element's own.
            $low = min((float) $settings['minfontsize'], $fontsize);
            $high = $fontsize;
            if ($measure($low) > $box) {
                $fontsize = $low;
            } else {
                while ($high - $low > self::FIT_STEP) {
                    $middle = ($low + $high) / 2;
                    if ($measure($middle) <= $box) {
                        $low = $middle;
                    } else {
                        $high = $middle;
                    }
                }
                $fontsize = $low;
            }
            $height = $measure($fontsize);
        }

        $offset = 0.0;
        if ($height < $box) {
            if ($settings['valign'] === 'M') {
                $offset = ($box - $height) / 2;
            } else if ($settings['valign'] === 'B') {
                $offset = $box - $height;
            }
        }

        return ['fontsize' => $fontsize, 'height' => $height, 'x' => $x, 'y' => $y + $offset, 'width' => $width];
    }

    /**
     * Measures the height a text takes on the PDF, leaving the PDF as it was.
     *
     * @param \pdf $pdf the pdf object, with the font set
     * @param string $html the text
     * @param float $x the left of the box
     * @param float $y the top of the box
     * @param float $width the width of the box
     * @param string $align the horizontal alignment
     * @return float the height in millimetres; PHP_FLOAT_MAX when the text runs past the page
     */
    protected static function measure(\pdf $pdf, string $html, float $x, float $y, float $width, string $align): float {
        $pdf->startTransaction();
        $page = $pdf->getPage();
        $pdf->writeHTMLCell($width, 0, $x, $y, self::fit_lists($pdf, $html, $width), 0, 1, false, true, $align, true);
        $height = $pdf->getPage() === $page ? $pdf->GetY() - $y : PHP_FLOAT_MAX;
        $pdf->rollbackTransaction(true);
        return $height;
    }

    /**
     * Keeps the lists of a text where TCPDF can draw them, and writes them as lines elsewhere.
     *
     * TCPDF can add pages for ever, until memory runs out, on a list whose indents leave no room in the box: an
     * ordered list in a narrow box, or deep lists. The box must be two indents wider than the list is deep. TCPDF's
     * indent follows the font size the PDF is set to.
     *
     * @param \pdf $pdf the pdf object, with the font the text prints in
     * @param string $html the text, cleaned
     * @param float $width the width of the box
     * @return string
     */
    private static function fit_lists(\pdf $pdf, string $html, float $width): string {
        $depth = html_sanitiser::list_depth($html);
        if ($depth === 0 || $width >= ($depth + 2) * $pdf->GetStringWidth('000000')) {
            return $html;
        }
        return html_sanitiser::lists_to_lines($html);
    }

    /**
     * Shows the element in the template editor: its box, with the text as the current user would get it.
     *
     * @return string the html
     */
    public function render_html() {
        global $USER, $OUTPUT;

        $settings = $this->get_settings();
        [$font, $attr] = element_helper::get_font($this);
        $style = '';
        if (preg_match('/^[a-z0-9]+$/D', $font)) {
            $style .= 'font-family: ' . $font . ';';
        }
        if (strpos($attr, 'B') !== false) {
            $style .= ' font-weight: bold;';
        }
        if (strpos($attr, 'I') !== false) {
            $style .= ' font-style: italic;';
        }
        if (preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/D', (string) $this->get_colour())) {
            $style .= ' color: ' . $this->get_colour() . ';';
        }
        $alignments = ['L' => 'left', 'C' => 'center', 'R' => 'right', 'J' => 'justify'];
        $style .= ' text-align: ' . $alignments[$settings['textalign']] . ';';
        $style .= ' line-height: ' . $settings['lineheight'] . ';';
        $style .= ' justify-content: ' . self::VERTICAL_ALIGNMENTS[$settings['valign']] . ';';

        $html = $this->get_html($USER, null, true);
        if (trim(strip_tags($html)) === '') {
            $html = s(get_string('pluginname', 'certificateelement_paragraph'));
        }
        return $OUTPUT->render_from_template('certificateelement_paragraph/box', [
            'height' => $settings['height'],
            'style' => trim($style),
            'html' => $html,
        ]);
    }
}
