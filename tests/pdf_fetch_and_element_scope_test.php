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

namespace tool_certificate;

use core_form\external\dynamic_form as dynamic_form_service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\local\variables;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * What a template author's text, image and element choices may reach.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(element_helper::class)]
#[CoversClass(edit_element_form::class)]
#[CoversClass(variables::class)]
#[CoversClass(\certificateelement_userfield\element::class)]
#[CoversClass(template::class)]
final class pdf_fetch_and_element_scope_test extends \advanced_testcase {
    /** @var string a one-pixel PNG, as an SVG embeds it */
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADEl'
        . 'EQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';

    /** @var \tool_certificate_generator */
    private \tool_certificate_generator $certgenerator;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Submits the element form as the template editor's modal does.
     *
     * @param array $args the modal's arguments: the element id, or the page and the element type
     * @param array $fields the form fields
     * @return array the web service's answer
     */
    private function submit_element(array $args, array $fields): array {
        $_POST['sesskey'] = sesskey();
        $formdata = $args + $fields + ['sesskey' => sesskey(), '_qf__tool_certificate_edit_element_form' => 1];
        return dynamic_form_service::execute(edit_element_form::class, http_build_query($formdata, '', '&'));
    }

    /**
     * A PDF that records the HTML written into a cell and the SVG drawn.
     *
     * @param array $written receives each HTML text written
     * @param array $svgs receives each SVG drawn
     * @return \pdf
     */
    private function recording_pdf(array &$written, array &$svgs): \pdf {
        $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['writeHTMLCell', 'ImageSVG'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(function () use (&$written) {
            $written[] = func_get_arg(4);
            return 0;
        });
        $pdf->method('ImageSVG')->willReturnCallback(function ($file) use (&$svgs) {
            $svgs[] = $file;
            return null;
        });
        $pdf->AddPage();
        return $pdf;
    }

    /**
     * A real TCPDF that records every file it reads for an image or a stylesheet instead of reading it.
     *
     * TCPDF reads an image through Image(), from a path or a URL, and a stylesheet through getCachedFileContents(); an
     * image written into the document reaches Image() as a string starting with `@`, which is no fetch.
     *
     * @return \pdf the PDF, with a public `fetched` list
     */
    private function fetch_recorder(): \pdf {
        $pdf = new class extends \pdf {
            /** @var array what TCPDF read: a path or URL, `css:` and a path or URL, or `@` for written data */
            public array $fetched = [];

            // phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod
            /**
             * Records the image TCPDF was about to read.
             *
             * Only the first argument is read; the others are TCPDF's own ({@see \TCPDF::Image()}).
             *
             * @param string $file the image TCPDF reads
             * @param mixed $x
             * @param mixed $y
             * @param mixed $w
             * @param mixed $h
             * @param mixed $type
             * @param mixed $link
             * @param mixed $align
             * @param mixed $resize
             * @param mixed $dpi
             * @param mixed $palign
             * @param mixed $ismask
             * @param mixed $imgmask
             * @param mixed $border
             * @param mixed $fitbox
             * @param mixed $hidden
             * @param mixed $fitonpage
             * @param mixed $alt
             * @param mixed $altimgs
             * @return bool
             */
            public function Image(
                $file,
                $x = null,
                $y = null,
                $w = 0,
                $h = 0,
                $type = '',
                $link = '',
                $align = '',
                $resize = false,
                $dpi = 300,
                $palign = '',
                $ismask = false,
                $imgmask = false,
                $border = 0,
                $fitbox = false,
                $hidden = false,
                $fitonpage = false,
                $alt = false,
                $altimgs = []
            ) {
                $this->fetched[] = str_starts_with((string) $file, '@') ? '@' : (string) $file;
                return false;
            }

            /**
             * Records the stylesheet TCPDF was about to read.
             *
             * @param string $file the file TCPDF reads
             * @return string
             */
            protected function getCachedFileContents($file) {
                $this->fetched[] = 'css:' . $file;
                return '';
            }
            // phpcs:enable
        };
        $pdf->AddPage();
        return $pdf;
    }

    /**
     * What TCPDF reads to draw an SVG.
     *
     * @param string $svg the SVG document
     * @return array the files TCPDF read
     */
    private function tcpdf_fetches_for_svg(string $svg): array {
        $pdf = $this->fetch_recorder();
        $pdf->ImageSVG('@' . $svg, 0, 0, 10, 10);
        return $pdf->fetched;
    }

    /**
     * What TCPDF reads to write an HTML text.
     *
     * @param string $html the HTML text
     * @return array the files TCPDF read
     */
    private function tcpdf_fetches_for_html(string $html): array {
        $pdf = $this->fetch_recorder();
        $pdf->writeHTMLCell(100, 0, 0, 0, $html);
        return $pdf->fetched;
    }

    /**
     * A file TCPDF can read as an image.
     *
     * @return string its path
     */
    private function local_image(): string {
        global $CFG;
        $path = $CFG->dirroot . '/lib/tests/fixtures/gd-logo.png';
        $this->assertFileExists($path);
        return $path;
    }

    /**
     * TCPDF reads an SVG element's name without its prefixes, bound or not: every spelling it reads as an image is
     * judged, and the cleaned SVG makes the real TCPDF read no file.
     */
    public function test_tcpdf_reads_no_file_an_svg_names_in_any_spelling(): void {
        $this->setAdminUser();
        $path = $this->local_image();
        $ns = 'xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10"';
        $fetchers = [
            'unbound prefix' => "<svg $ns><x:image xlink:href=\"$path\" width=\"1\" height=\"1\"/><rect width=\"1\"/></svg>",
            'two prefixes' => "<svg $ns><a:b:image xlink:href=\"$path\" width=\"1\" height=\"1\"/><rect width=\"1\"/></svg>",
            'bound prefix' => "<svg $ns xmlns:s=\"http://www.w3.org/2000/svg\"><s:image xlink:href=\"$path\" width=\"1\" "
                . 'height="1"/><rect width="1"/></svg>',
            'defined, then used' => "<svg $ns><defs><image id=\"i\" xlink:href=\"$path\" width=\"1\" height=\"1\"/></defs>"
                . '<use xlink:href="#i"/><rect width="1"/></svg>',
        ];
        foreach ($fetchers as $case => $svg) {
            // The force: the real TCPDF reads the file the raw SVG names.
            $this->assertSame([$path], $this->tcpdf_fetches_for_svg($svg), $case);
            $clean = element_helper::svg_without_fetches($svg);
            $this->assertNotNull($clean, $case);
            $this->assertSame([], $this->tcpdf_fetches_for_svg($clean), $case);
            // Control: the drawing around the image stays.
            $this->assertStringContainsString('<rect', $clean, $case);
        }

        // The same through the image element's own door: a stored SVG drawn on a real PDF.
        $template = $this->certgenerator->create_template((object) ['name' => 'SVG']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element(
            $pageid,
            'image',
            ['image' => file_get_unused_draft_itemid(), 'width' => 10, 'height' => 10]
        );
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $template->get_context()->id,
            'component' => 'tool_certificate',
            'filearea' => 'element',
            'itemid' => $element->get_id(),
            'filepath' => '/',
            'filename' => 'logo.svg',
        ], $fetchers['unbound prefix']);
        $pdf = $this->fetch_recorder();
        element_helper::render_image($pdf, $element, $file, [], 10, 10);
        $this->assertSame([], $pdf->fetched);
    }

    /**
     * An image is kept only when what it embeds is a PNG, JPEG or GIF by its content, as TCPDF tells the type of what
     * it decodes; an SVG declared as a PNG goes.
     */
    public function test_an_svg_keeps_only_images_whose_content_is_a_bitmap(): void {
        $ns = 'xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10"';
        $inner = '<svg xmlns="http://www.w3.org/2000/svg"><image href="http://internal.invalid/x.png"/></svg>';
        $disguised = 'data:image/png;base64,' . base64_encode($inner);
        $svg = "<svg $ns><image xlink:href=\"$disguised\" width=\"1\" height=\"1\"/>"
            . '<image xlink:href="' . self::PNG . '" width="1" height="1"/></svg>';

        $clean = (string) element_helper::svg_without_fetches($svg);

        $this->assertStringNotContainsString($disguised, $clean);
        // Control in the same document: the real PNG stays, and the real TCPDF draws it from the document itself.
        $this->assertStringContainsString(self::PNG, $clean);
        $this->assertSame(['@'], $this->tcpdf_fetches_for_svg($clean));
    }

    /**
     * An SVG with a document type is not drawn: its entities are expanded by TCPDF's parser, which the cleaner would
     * not have read.
     */
    public function test_an_svg_with_a_document_type_is_not_drawn(): void {
        $body = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><text>&t;</text><rect width="1"/></svg>';
        $this->assertNull(element_helper::svg_without_fetches('<!DOCTYPE svg [<!ENTITY t "text">]>' . $body));
        $public = '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">';
        $this->assertNull(element_helper::svg_without_fetches($public . str_replace('&t;', 't', $body)));
        // Control: the same drawing without a document type is drawn.
        $this->assertStringContainsString('<rect', (string) element_helper::svg_without_fetches(str_replace('&t;', 't', $body)));
    }

    /**
     * Pins of what the real TCPDF does not read: an element whose name differs in case, an SVG filter's image, a `use`
     * that names another file, a processing instruction; and an HTML tag with a space after its `<`. The cleaners leave
     * these as they are.
     */
    public function test_tcpdf_reads_no_file_for_spellings_it_does_not_read_as_a_fetch(): void {
        $path = $this->local_image();
        $ns = 'xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10"';
        $svgs = [
            "<svg $ns><IMAGE xlink:href=\"$path\" width=\"1\" height=\"1\"/></svg>",
            "<svg $ns><Image xlink:href=\"$path\" width=\"1\" height=\"1\"/></svg>",
            "<svg $ns><filter id=\"f\"><feImage xlink:href=\"$path\"/></filter><rect filter=\"url(#f)\" width=\"1\"/></svg>",
            "<svg $ns><use xlink:href=\"$path#i\"/></svg>",
            "<?xml-stylesheet href=\"$path\"?><svg $ns><rect width=\"1\"/></svg>",
        ];
        foreach ($svgs as $svg) {
            $this->assertSame([], $this->tcpdf_fetches_for_svg($svg), $svg);
        }
        $html = [
            "a < img src=\"$path\" width=\"5\" height=\"5\"> b",
            "a <\nimg src=\"$path\"> b",
            "a </ img src=\"$path\"> b",
            "< link type=\"text/css\" href=\"$path\"> b",
            "<\tlink type=\"text/css\" href=\"$path\"> b",
        ];
        foreach ($html as $text) {
            $this->assertSame([], $this->tcpdf_fetches_for_html($text), $text);
            $this->assertSame([], $this->tcpdf_fetches_for_html(element_helper::without_fetches($text)), $text);
        }
        // Control: the real TCPDF reads the file of the spellings it does read, and the cleaners remove them.
        $image = "<svg $ns><image xlink:href=\"$path\" width=\"1\" height=\"1\"/></svg>";
        $this->assertSame([$path], $this->tcpdf_fetches_for_svg($image));
        $this->assertSame([], $this->tcpdf_fetches_for_svg((string) element_helper::svg_without_fetches($image)));
        $this->assertSame([$path], $this->tcpdf_fetches_for_html("a <img src=\"$path\" width=\"5\" height=\"5\"> b"));
        $this->assertSame(['css:' . $path], $this->tcpdf_fetches_for_html("<link type=\"text/css\" href=\"$path\"> b"));
        $this->assertSame([], $this->tcpdf_fetches_for_html(element_helper::without_fetches("a <img src=\"$path\"> b")));
    }

    /**
     * The text element writes no image or stylesheet TCPDF would fetch, in any spelling TCPDF reads.
     */
    public function test_a_text_element_writes_nothing_tcpdf_fetches(): void {
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Fetch']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $text = 'Kept <b>bold</b>'
            . '<img src="http://169.254.169.254/latest/meta-data/">'
            . '<IMG SRC="/etc/passwd">'
            . '<img/src="http://internal.invalid/a.png">'
            . '<link rel="stylesheet" type="text/css" href="http://internal.invalid/a.css">'
            . '<LINK type="text/css" href="/etc/hosts">';
        $element = $this->certgenerator->create_element($pageid, 'text', ['text' => $text]);

        $written = [];
        $svgs = [];
        $element->render($this->recording_pdf($written, $svgs), false, $this->getDataGenerator()->create_user(), null);

        $this->assertCount(1, $written);
        $fetched = '/<\s*\/?\s*img|<link|internal\.invalid|169\.254|etc\/(passwd|hosts)/i';
        $this->assertDoesNotMatchRegularExpression($fetched, $written[0]);
        // Control in the same render: the text and its formatting are printed.
        $this->assertStringContainsString('Kept <b>bold</b>', $written[0]);
    }

    /**
     * The helper mirrors TCPDF's own reading: a tag it reads as an image goes, a text that only mentions one stays.
     */
    public function test_without_fetches_reads_tags_as_tcpdf_does(): void {
        $this->assertSame('a b', element_helper::without_fetches('a <img src="x"/>b'));
        $this->assertSame('', element_helper::without_fetches('<img src="x"><link href="y" type="text/css">'));
        // Removing an image or a link cannot join a stylesheet link out of the pieces around it, at any depth.
        $this->assertStringNotContainsString('<link', element_helper::without_fetches('<<img x>link href="y">'));
        $nested = '<l<l<link>ink>ink type="text/css" href="http://internal.invalid/x.css">';
        $this->assertStringNotContainsString('<link', element_helper::without_fetches($nested));
        $this->assertStringNotContainsString('<link', element_helper::without_fetches('<li<li<link>nk>nk type="text/css">'));
        // TCPDF drops a NUL inside a tag after reading it.
        $nul = "<im\0g src=\"http://internal.invalid/a.png\">";
        $this->assertStringNotContainsString('src', element_helper::without_fetches($nul));
        $this->assertSame('&lt;img src="x"&gt; <i>i</i>', element_helper::without_fetches('&lt;img src="x"&gt; <i>i</i>'));
    }

    /**
     * An SVG keeps only the images written into the file as PNG, JPEG or GIF, and one that is not XML is not drawn.
     */
    public function test_an_svg_draws_no_image_tcpdf_would_fetch(): void {
        $png = self::PNG;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
            . '<image xlink:href="http://169.254.169.254/x.png" width="1" height="1"/>'
            . '<image xlink:href="/etc/passwd" width="1" height="1"/>'
            . '<image href="file:///etc/passwd" width="1" height="1"/>'
            . '<image href="' . $png . '" xlink:href="http://169.254.169.254/both.png" width="1" height="1"/>'
            . '<image xlink:href="data:image/svg+xml;base64,' . base64_encode('<svg/>') . '" width="1" height="1"/>'
            . '<image xlink:href="' . $png . '" width="1" height="1"/>'
            . '<rect width="1" height="1"/></svg>';

        $clean = element_helper::svg_without_fetches($svg);

        $this->assertNotNull($clean);
        $this->assertDoesNotMatchRegularExpression('/169\.254|etc\/passwd|svg\+xml/', $clean);
        // Control: the embedded PNG and the drawing stay.
        $this->assertStringContainsString($png, $clean);
        $this->assertStringContainsString('<rect', $clean);
        $this->assertNull(element_helper::svg_without_fetches('<svg><image xlink:href="http://x"></svg'));
        // TCPDF reads `xlink:href` by its written name: a prefix the file never declares still names the link it fetches.
        $unbound = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            . '<image href="' . $png . '" xlink:href="http://169.254.169.254/unbound.png"/></svg>';
        $this->assertStringNotContainsString('169.254', (string) element_helper::svg_without_fetches($unbound));
    }

    /**
     * The image element hands TCPDF the cleaned SVG of its stored file, and draws nothing for one it cannot read.
     */
    public function test_the_image_element_draws_the_cleaned_svg(): void {
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'SVG']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element(
            $pageid,
            'image',
            ['image' => file_get_unused_draft_itemid(), 'width' => 10, 'height' => 10]
        );
        $fs = get_file_storage();
        $record = [
            'contextid' => $template->get_context()->id,
            'component' => 'tool_certificate',
            'filearea' => 'element',
            'itemid' => $element->get_id(),
            'filepath' => '/',
            'filename' => 'logo.svg',
        ];
        $file = $fs->create_file_from_string($record, '<svg xmlns="http://www.w3.org/2000/svg" '
            . 'xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">'
            . '<image xlink:href="http://169.254.169.254/x.png" width="1" height="1"/><rect width="1" height="1"/></svg>');
        $this->assertSame('image/svg+xml', $file->get_mimetype());

        $written = [];
        $svgs = [];
        element_helper::render_image($this->recording_pdf($written, $svgs), $element, $file, [], 10, 10);
        $this->assertCount(1, $svgs);
        $this->assertStringStartsWith('@', $svgs[0]);
        $this->assertStringNotContainsString('169.254', $svgs[0]);
        $this->assertStringContainsString('<rect', $svgs[0]);

        $broken = $fs->create_file_from_string(['filename' => 'broken.svg'] + $record, '<svg><image xlink:href="http://x"');
        $svgs = [];
        element_helper::render_image($this->recording_pdf($written, $svgs), $element, $broken, [], 10, 10);
        $this->assertSame([], $svgs);
    }

    /**
     * What an image file is drawn as follows from its bytes, never from the name core derived its type from: SVG
     * bytes named `.png` take the cleaned SVG path, raster bytes named `.svg` are drawn as a raster, and bytes that
     * are neither are not drawn.
     */
    public function test_an_image_is_drawn_by_its_content_and_not_by_its_name(): void {
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Disguised']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element(
            $pageid,
            'image',
            ['image' => file_get_unused_draft_itemid(), 'width' => 10, 'height' => 10]
        );
        $fs = get_file_storage();
        $record = [
            'contextid' => $template->get_context()->id,
            'component' => 'tool_certificate',
            'filearea' => 'element',
            'itemid' => $element->get_id(),
            'filepath' => '/',
        ];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">'
            . '<image xlink:href="http://169.254.169.254/x.png" width="1" height="1"/><rect width="1" height="1"/></svg>'
            . '<!--x.svg?-->';
        $png = base64_decode(substr(self::PNG, strlen('data:image/png;base64,')));
        $cases = [
            'svg named png' => ['x.png', $svg, 0, 1],
            'png named svg' => ['y.svg', $png, 1, 0],
            'garbage named png' => ['z.png', 'not an image', 0, 0],
            'garbage named svg' => ['w.svg', 'not an image', 0, 0],
            'png named png' => ['v.png', $png, 1, 0],
        ];
        foreach ($cases as $case => [$name, $bytes, $rasters, $svgs]) {
            $file = $fs->create_file_from_string(['filename' => $name] + $record, $bytes);
            $drawnraster = [];
            $drawnsvg = [];
            $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['Image', 'ImageSVG'])->getMock();
            $pdf->method('Image')->willReturnCallback(function ($data) use (&$drawnraster) {
                $drawnraster[] = $data;
                return null;
            });
            $pdf->method('ImageSVG')->willReturnCallback(function ($data) use (&$drawnsvg) {
                $drawnsvg[] = $data;
                return null;
            });
            element_helper::render_image($pdf, $element, $file, [], 10, 10);
            $this->assertCount($rasters, $drawnraster, $case);
            $this->assertCount($svgs, $drawnsvg, $case);
            if ($svgs) {
                $this->assertStringNotContainsString('169.254', $drawnsvg[0], $case);
                $this->assertStringContainsString('<rect', $drawnsvg[0], $case);
            }
        }
    }

    /**
     * The image element keeps the file manager's limit of one file, whatever the draft area holds.
     */
    public function test_the_image_element_saves_one_file_from_the_draft(): void {
        global $USER;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Image']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $draftid = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        foreach (['a.png', 'b.png', 'c.png'] as $name) {
            $fs->create_file_from_string([
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftid,
                'filepath' => '/',
                'filename' => $name,
            ], 'image');
        }

        $element = $this->certgenerator->create_element($pageid, 'image', ['image' => $draftid, 'width' => 10]);

        $files = $fs->get_area_files($template->get_context()->id, 'tool_certificate', 'element', $element->get_id(), '', false);
        $this->assertCount(1, $files);
    }

    /**
     * A regeneration reads the issue's data again: a row loaded before an erasure does not write the erased data back.
     */
    public function test_a_regeneration_does_not_write_back_an_old_copy_of_the_issue(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Regenerate']);
        $this->certgenerator->create_page($template);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Lima']);
        $this->redirectMessages();
        $issueid = $template->issue_certificate($user->id, null, ['secret' => 'old answer']);
        $stale = $DB->get_record('tool_certificate_issues', ['id' => $issueid]);
        $this->assertStringContainsString('old answer', $stale->data);

        // An erasure runs while a regeneration task holds the row it read before.
        $DB->set_field('tool_certificate_issues', 'data', json_encode(['erased' => true]), ['id' => $issueid]);
        $DB->set_field('tool_certificate_issues', 'expires', 1999999999, ['id' => $issueid]);
        $template->create_issue_file($stale, true);

        $data = json_decode($DB->get_field('tool_certificate_issues', 'data', ['id' => $issueid]), true);
        $this->assertArrayNotHasKey('secret', $data);
        $this->assertTrue($data['erased']);
        $this->assertSame(1999999999, (int) $DB->get_field('tool_certificate_issues', 'expires', ['id' => $issueid]));
        // Control: the regeneration still wrote what it is for, the holder's current name.
        $this->assertSame('Ana Lima', $data['userfullname']);
    }

    /**
     * An element type the administrator disabled cannot be added through the element form.
     */
    public function test_a_disabled_element_type_cannot_be_added(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Disabled']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $args = ['pageid' => $pageid, 'element' => 'text'];
        $fields = ['name' => 'T', 'text' => 'Hello', 'font' => 'freesans', 'fontsize' => 12, 'colour' => '#000000',
            'posx' => 0, 'posy' => 0, 'width' => 0, 'refpoint' => 0];
        set_config('disabled', 1, 'certificateelement_text');

        try {
            $this->submit_element($args, $fields);
            $this->fail('A disabled element type was added');
        } catch (\moodle_exception $e) {
            $this->assertSame('elementtypenotavailable', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));

        // Control: the same submission with the type enabled again.
        set_config('disabled', 0, 'certificateelement_text');
        $result = $this->submit_element($args, $fields);
        $this->assertTrue($result['submitted']);
        $this->assertSame(1, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));
    }

    /**
     * A disabled element type declares no variable, though core still calls its hook callback.
     */
    public function test_a_disabled_element_type_declares_no_variable(): void {
        $this->setAdminUser();
        $this->assertArrayHasKey('user:fullname', variables::get_all());

        set_config('disabled', 1, 'certificateelement_userfield');

        $this->assertArrayNotHasKey('user:fullname', variables::get_all());
    }

    /**
     * An author who may not see other users' identity or hidden profile fields cannot choose one to print.
     */
    public function test_an_author_chooses_only_fields_they_may_see(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $category = $this->getDataGenerator()->create_category();
        $catcontext = \context_coursecat::instance($category->id);
        $template = $this->certgenerator->create_template((object) ['name' => 'Fields', 'categoryid' => $category->id]);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $hidden = $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'secret',
            'name' => 'Secret', 'visible' => PROFILE_VISIBLE_NONE]);
        $public = $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'motto',
            'name' => 'Motto', 'visible' => PROFILE_VISIBLE_ALL]);
        // The element lists custom fields through availability_profile, which keeps them for the request.
        \availability_profile\condition::wipe_static_cache();
        $this->setAdminUser();
        $kept = $this->certgenerator->create_element($pageid, 'userfield', ['name' => 'Kept', 'userfield' => 'email']);

        // An author who manages templates in the category and holds nothing about users.
        $roleid = create_role('Template author', 'templateauthor', '');
        assign_capability('tool/certificate:manage', CAP_ALLOW, $roleid, $catcontext->id);
        $author = $this->getDataGenerator()->create_user();
        role_assign($roleid, $author->id, $catcontext->id);
        $this->setUser($author);
        // The convenient fact: the author manages this template.
        $this->assertTrue($template->can_manage());
        $this->assertFalse(has_capability('moodle/site:viewuseridentity', $catcontext));

        $args = ['pageid' => $pageid, 'element' => 'userfield'];
        // The menu the author is shown offers neither field.
        $menu = (new edit_element_form(null, null, 'post', '', [], true, $args, true))->render();
        $this->assertStringNotContainsString('value="email"', $menu);
        $this->assertStringNotContainsString('value="' . $hidden->id . '"', $menu);
        $this->assertStringContainsString('value="' . $public->id . '"', $menu);
        $fields = ['name' => 'U', 'font' => 'freesans', 'fontsize' => 12, 'colour' => '#000000', 'posx' => 0, 'posy' => 0,
            'width' => 0, 'refpoint' => 0];
        $before = $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]);
        foreach (['email', 'idnumber', (string) $hidden->id] as $field) {
            $result = $this->submit_element($args, $fields + ['userfield' => $field]);
            $this->assertFalse($result['submitted'], 'Field ' . $field);
            $this->assertSame($before, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));
        }
        $this->assertFalse(variables::get_all()['user:email']->is_listed());
        $this->assertFalse(variables::get_all()['user:profile_secret']->is_listed());

        // An author who may see the site's identity fields chooses those, and no other identity column.
        assign_capability('moodle/site:viewuseridentity', CAP_ALLOW, $roleid, $catcontext->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame('email', $CFG->showuseridentity);
        $this->assertTrue(\certificateelement_userfield\element::author_can_choose('email', $catcontext));
        $this->assertFalse(\certificateelement_userfield\element::author_can_choose('idnumber', $catcontext));
        unassign_capability('moodle/site:viewuseridentity', $roleid, $catcontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Controls: the name and a field everybody sees are saved, and so is the field an element already prints.
        foreach (['fullname', (string) $public->id] as $field) {
            $this->assertTrue($this->submit_element($args, $fields + ['userfield' => $field])['submitted'], 'Field ' . $field);
        }
        $this->assertSame($before + 2, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));
        $rename = $this->submit_element(['id' => $kept->get_id()], ['name' => 'Renamed', 'userfield' => 'email'] + $fields);
        $this->assertTrue($rename['submitted']);
        $this->assertTrue(variables::get_all()['user:fullname']->is_listed());

        // And an administrator may choose every field.
        $this->setAdminUser();
        $this->assertTrue(variables::get_all()['user:email']->is_listed());
        $this->assertTrue(variables::get_all()['user:profile_secret']->is_listed());
    }

    /**
     * A paragraph offers and accepts a user variable as the template's own context allows, not as any other category
     * the author manages does.
     */
    public function test_a_paragraph_offers_user_variables_by_the_template_context(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'secret',
            'name' => 'Secret', 'visible' => PROFILE_VISIBLE_PRIVATE]);
        \availability_profile\condition::wipe_static_cache();
        $open = $this->getDataGenerator()->create_category();
        $closed = $this->getDataGenerator()->create_category();
        $this->setAdminUser();
        $opentemplate = $this->certgenerator->create_template((object) ['name' => 'Open', 'categoryid' => $open->id]);
        $closedtemplate = $this->certgenerator->create_template((object) ['name' => 'Closed', 'categoryid' => $closed->id]);
        $openpage = $this->certgenerator->create_page($opentemplate)->get_id();
        $closedpage = $this->certgenerator->create_page($closedtemplate)->get_id();

        // An author who manages both categories and sees every profile detail in only one of them.
        $roleid = create_role('Template author', 'templateauthor', '');
        assign_capability('tool/certificate:manage', CAP_ALLOW, $roleid, \context_system::instance()->id);
        $author = $this->getDataGenerator()->create_user();
        foreach ([$open, $closed] as $category) {
            role_assign($roleid, $author->id, \context_coursecat::instance($category->id)->id);
        }
        $detailsroleid = create_role('Details reader', 'detailsreader', '');
        assign_capability('moodle/user:viewalldetails', CAP_ALLOW, $detailsroleid, \context_system::instance()->id);
        role_assign($detailsroleid, $author->id, \context_coursecat::instance($open->id)->id);
        $this->setUser($author);
        // The convenient fact: the author may choose the field somewhere.
        $this->assertTrue(\certificateelement_userfield\element::author_can_choose_somewhere(
            (string) $DB->get_field('user_info_field', 'id', ['shortname' => 'secret'])
        ));

        $fields = ['name' => 'P', 'text' => 'Secret: {{user:profile_secret}}', 'font' => 'freesans', 'fontsize' => 12,
            'colour' => '#000000', 'posx' => 0, 'posy' => 0, 'width' => 100, 'refpoint' => 0];
        $closedargs = ['pageid' => $closedpage, 'element' => 'paragraph'];
        $menu = (new edit_element_form(null, null, 'post', '', [], true, $closedargs, true))->render();
        $this->assertStringNotContainsString('{{user:profile_secret}}', $menu);
        $this->assertFalse($this->submit_element($closedargs, $fields)['submitted']);
        $this->assertSame(0, $DB->count_records('tool_certificate_elements', ['pageid' => $closedpage]));

        // Control: the template of the category where the author sees every detail offers and saves it.
        $openargs = ['pageid' => $openpage, 'element' => 'paragraph'];
        $menu = (new edit_element_form(null, null, 'post', '', [], true, $openargs, true))->render();
        $this->assertStringContainsString('{{user:profile_secret}}', $menu);
        $this->assertTrue($this->submit_element($openargs, $fields)['submitted']);
        $this->assertSame(1, $DB->count_records('tool_certificate_elements', ['pageid' => $openpage]));
    }

    /**
     * A WebP image, a type the forms accept, is printed: as a PNG, which keeps its transparency, also when an SVG
     * embeds it.
     */
    public function test_a_webp_image_is_printed(): void {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('The GD library of this PHP has no WebP');
        }
        $this->setAdminUser();
        $image = imagecreatetruecolor(4, 4);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 200, 10, 10, 127));
        ob_start();
        imagewebp($image, null, 100);
        $webp = ob_get_clean();
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($webp)[2]);

        $template = $this->certgenerator->create_template((object) ['name' => 'WebP']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $draftid = $this->draft_with('logo.webp', $webp);
        $answer = $this->submit_element(
            ['pageid' => $pageid, 'element' => 'image'],
            ['name' => 'Logo', 'image' => $draftid, 'width' => 10, 'height' => 10, 'posx' => 1, 'posy' => 1]
        );
        $this->assertTrue($answer['submitted'], $answer['html'] ?? '');
        $page = template::instance($template->get_id())->get_pages()[$pageid];
        $elements = $page->get_elements();
        $element = reset($elements);

        $drawn = [];
        $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['Image', 'ImageSVG'])->getMock();
        $pdf->expects($this->once())->method('Image')->willReturnCallback(function ($data) use (&$drawn) {
            $drawn[] = $data;
            return null;
        });
        $pdf->expects($this->never())->method('ImageSVG');
        $element->render($pdf, false, get_admin(), null);
        $png = substr($drawn[0], 1);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($png)[2]);
        $printed = imagecreatefromstring($png);
        $this->assertSame(127, imagecolorsforindex($printed, imagecolorat($printed, 1, 1))['alpha']);

        // Embedded in an SVG: written again as a PNG there.
        $link = 'data:image/webp;base64,' . base64_encode($webp);
        $svg = element_helper::svg_without_fetches('<svg xmlns="http://www.w3.org/2000/svg" '
            . 'xmlns:xlink="http://www.w3.org/1999/xlink"><image xlink:href="' . $link . '" width="1" height="1"/></svg>');
        $this->assertSame(1, preg_match('/href="data:image\/png;base64,([^"]+)"/', $svg, $embedded));
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring(base64_decode($embedded[1]))[2]);
    }

    /**
     * A draft area of the current user that holds one file.
     *
     * @param string $name the file name
     * @param string $content its bytes
     * @return int the draft item id
     */
    private function draft_with(string $name, string $content): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $name,
        ], $content);
        return $draftid;
    }

    /**
     * An image the certificate cannot print is refused by the element forms, uploaded or shared, and by the shared
     * images form, before it is stored. One stored before stays, so the element can still be edited.
     */
    public function test_an_image_that_cannot_be_printed_is_refused_at_save(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Refused']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $compressed = gzencode('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
        $png = base64_decode(substr(self::PNG, strlen('data:image/png;base64,')));
        $fields = ['name' => 'Logo', 'width' => 10, 'height' => 10, 'posx' => 1, 'posy' => 1];
        foreach (['image', 'digitalsignature'] as $type) {
            $args = ['pageid' => $pageid, 'element' => $type];
            $bad = $this->submit_element($args, $fields + ['image' => $this->draft_with('logo.svgz', $compressed)]);
            $this->assertFalse($bad['submitted'], $type);
            $this->assertStringContainsString('cannot be printed on a certificate: logo.svgz', $bad['html'], $type);
            $this->assertSame(0, $DB->count_records('tool_certificate_elements', ['element' => $type]));
            // Control: a PNG.
            $good = $this->submit_element($args, $fields + ['image' => $this->draft_with('logo.png', $png)]);
            $this->assertTrue($good['submitted'], $type);
        }

        // The element's stored image cannot be printed (saved by an older version): its position can still change.
        $doctype = '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['element' => 'image']);
        $context = $template->get_context();
        get_file_storage()->delete_area_files($context->id, 'tool_certificate', 'element', $id);
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'tool_certificate',
            'filearea' => 'element', 'itemid' => $id, 'filepath' => '/', 'filename' => 'old.svg'], $doctype);
        $kept = $this->submit_element(
            ['id' => $id],
            ['posx' => 7, 'image' => $this->draft_with('old.svg', $doctype)] + $fields
        );
        $this->assertTrue($kept['submitted'], $kept['html'] ?? '');
        $this->assertEquals(7, $DB->get_field('tool_certificate_elements', 'posx', ['id' => $id]));

        // A shared image, chosen by its id.
        $shared = ['contextid' => \context_system::instance()->id, 'component' => 'tool_certificate', 'filearea' => 'image',
            'itemid' => 0, 'filepath' => '/'];
        $badfile = get_file_storage()->create_file_from_string($shared + ['filename' => 'shared.svgz'], $compressed);
        $goodfile = get_file_storage()->create_file_from_string($shared + ['filename' => 'shared.png'], $png);
        $empty = ['image' => file_get_unused_draft_itemid()];
        $args = ['pageid' => $pageid, 'element' => 'image'];
        $bad = $this->submit_element($args, $fields + $empty + ['fileid' => $badfile->get_id()]);
        $this->assertFalse($bad['submitted']);
        $this->assertStringContainsString('cannot be printed on a certificate: shared.svgz', $bad['html']);
        $this->assertTrue($this->submit_element($args, $fields + $empty + ['fileid' => $goodfile->get_id()])['submitted']);

        // The shared images form: a new one is refused, the one stored before is not.
        $form = new upload_image_form();
        $errors = $form->validation(['certificateimage' => $this->draft_with('new.svgz', $compressed . 'x')], []);
        $this->assertStringContainsString('new.svgz', $errors['certificateimage']);
        $this->assertSame([], $form->validation(['certificateimage' => $this->draft_with('shared.svgz', $compressed)], []));
        $this->assertSame([], $form->validation(['certificateimage' => $this->draft_with('new.png', $png)], []));
    }
}
