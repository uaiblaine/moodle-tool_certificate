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

namespace tool_certificate\local;

/**
 * A value a certificate text may print: its key, its label and the function that reads it.
 *
 * A key is a group and a name (`user:fullname`), written `{{user:fullname}}` in a text; a variable
 * with formats (a date) is also written `{{issue:date|strftimedatefullshort}}`. The value is plain
 * text: the element printing it escapes it for its own output.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class variable {
    /** @var string pattern of a key: a lower-case group, a colon, a name as core spells a short name */
    public const KEY_PATTERN = '[a-z][a-z0-9_]*:[A-Za-z0-9_-]+';

    /** @var string pattern of a format name */
    public const FORMAT_PATTERN = '[A-Za-z0-9_]+';

    /** @var string the key */
    private string $key;

    /** @var string the label shown to template authors, plain text */
    private string $label;

    /** @var string the label of the group the variable is listed under */
    private string $group;

    /** @var \Closure reads the value: (stdClass $user, ?stdClass $issue, bool $preview, string $format): string */
    private \Closure $resolver;

    /** @var array format names the variable accepts, mapped to an example of each */
    private array $formats;

    /** @var bool whether template authors may choose the variable (an unlisted one still prints in a saved text) */
    private bool $listed;

    /** @var \Closure|null reads the value as HTML: (stdClass $user, ?stdClass $issue, bool $preview): string */
    private ?\Closure $htmlresolver;

    /**
     * Constructor.
     *
     * @param string $key the key, matching {@see self::KEY_PATTERN}
     * @param string $label the label shown to template authors, plain text (not escaped for HTML)
     * @param string $group the label of the group the variable is listed under, plain text
     * @param callable $resolver reads the plain-text value from ($user, $issue, $preview, $format); in a preview
     *     $issue is null or the unsaved issue the preview carries, and $format is '' for the default or one of $formats
     * @param array $formats format names the variable accepts, mapped to an example of each (empty for none)
     * @param bool $listed whether template authors may choose the variable: an unlisted one is neither offered nor
     *     accepted in a text being saved, and still prints where a saved text names it, as the element it comes from
     *     prints a choice no longer offered
     * @param callable|null $htmlresolver for a value written as formatted text, reads it as HTML from
     *     ($user, $issue, $preview). The HTML is as the value was written: whoever prints it cleans it first
     * @throws \coding_exception for a key or a format name that does not match its pattern
     */
    public function __construct(
        string $key,
        string $label,
        string $group,
        callable $resolver,
        array $formats = [],
        bool $listed = true,
        ?callable $htmlresolver = null
    ) {
        if (!preg_match('/^' . self::KEY_PATTERN . '$/D', $key)) {
            throw new \coding_exception("Invalid certificate variable key '{$key}'");
        }
        foreach (array_keys($formats) as $format) {
            if (!preg_match('/^' . self::FORMAT_PATTERN . '$/D', (string) $format)) {
                throw new \coding_exception("Invalid format '{$format}' of the certificate variable '{$key}'");
            }
        }
        $this->key = $key;
        $this->label = $label;
        $this->group = $group;
        $this->resolver = \Closure::fromCallable($resolver);
        $this->formats = $formats;
        $this->listed = $listed;
        $this->htmlresolver = $htmlresolver === null ? null : \Closure::fromCallable($htmlresolver);
    }

    /**
     * Returns the key.
     *
     * @return string
     */
    public function get_key(): string {
        return $this->key;
    }

    /**
     * Returns the label shown to template authors.
     *
     * @return string
     */
    public function get_label(): string {
        return $this->label;
    }

    /**
     * Returns the label of the group the variable is listed under.
     *
     * @return string
     */
    public function get_group(): string {
        return $this->group;
    }

    /**
     * Returns the format names the variable accepts, mapped to an example of each.
     *
     * @return array
     */
    public function get_formats(): array {
        return $this->formats;
    }

    /**
     * Whether template authors may choose the variable in a text they save.
     *
     * @return bool
     */
    public function is_listed(): bool {
        return $this->listed;
    }

    /**
     * Whether a format name is one this variable accepts ('' is the default and always accepted).
     *
     * @param string $format the format name
     * @return bool
     */
    public function accepts_format(string $format): bool {
        return $format === '' || array_key_exists($format, $this->formats);
    }

    /**
     * Reads the value for a user and an issue.
     *
     * A format the variable does not accept (a stored text older than a change of its list) prints
     * in the default format, so an issued certificate never loses the value.
     *
     * @param \stdClass $user the user the certificate is for
     * @param \stdClass|null $issue the issue; in a preview, null or the unsaved issue the preview carries
     * @param bool $preview whether this is a preview
     * @param string $format a format name, or '' for the default
     * @return string the value, as plain text
     */
    public function resolve(\stdClass $user, ?\stdClass $issue, bool $preview, string $format = ''): string {
        if (!$this->accepts_format($format)) {
            $format = '';
        }
        return (string) ($this->resolver)($user, $issue, $preview, $format);
    }

    /**
     * Whether the value is formatted text, which {@see self::resolve_html()} reads.
     *
     * @return bool
     */
    public function is_rich(): bool {
        return $this->htmlresolver !== null;
    }

    /**
     * Reads a rich value as HTML. The caller cleans it before printing it.
     *
     * @param \stdClass $user the user the certificate is for
     * @param \stdClass|null $issue the issue; in a preview, null or the unsaved issue the preview carries
     * @param bool $preview whether this is a preview
     * @return string the HTML, not cleaned
     */
    public function resolve_html(\stdClass $user, ?\stdClass $issue, bool $preview): string {
        return (string) ($this->htmlresolver)($user, $issue, $preview);
    }
}
