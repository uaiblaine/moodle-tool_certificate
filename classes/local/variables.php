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

use tool_certificate\element_helper;
use tool_certificate\hook\collect_variables;

/**
 * Reads, checks and replaces the variables of a certificate text.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class variables {
    /** @var string a variable as written in a text: `{{key}}` or `{{key|format}}`, spaces allowed inside the braces */
    public const TOKEN_PATTERN = '/\{\{\s*(' . variable::KEY_PATTERN . ')(?:\s*\|\s*(' . variable::FORMAT_PATTERN . '))?\s*\}\}/';

    /** @var string what {@see self::find_invalid()} reports for a text its pattern cannot read */
    public const UNREADABLE = '{{...}}';

    /** @var string anything written between double braces, the text {@see self::find_invalid()} checks */
    private const BRACES_PATTERN = '/\{\{.*?\}\}/s';

    /**
     * @var string {@see self::TOKEN_PATTERN} with the paragraph around it when it holds nothing else: the opening
     *     tag, its style, the key, the format and the closing tag
     */
    private const WRAPPED_PATTERN = '/(<p( style="[^"<>]*")?>\s*)?\{\{\s*(' . variable::KEY_PATTERN . ')(?:\s*\|\s*('
        . variable::FORMAT_PATTERN . '))?\s*\}\}(?(1)(\s*<\/p>))/';

    /**
     * Returns every variable the installed plugins declare.
     *
     * @param \context|null $context the context of the template the variables are offered for: whether an author may
     *     choose one is decided in it ({@see variable::is_listed()}); null for no one template
     * @return variable[] keyed by their key, in the order the plugins declared them
     */
    public static function get_all(?\context $context = null): array {
        $hook = new collect_variables($context);
        $manager = \core\di::get(\core\hook\manager::class);
        // Core calls a subplugin's callback whether or not the administrator disabled it, so the disabled element types
        // are left out here: their variables are neither offered nor printed, as their elements are not.
        $components = [];
        foreach ($manager->get_callbacks_for_hook(collect_variables::class) as $definition) {
            $components[$definition['callback']] = $definition['component'];
        }
        $enabled = element_helper::get_enabled_plugins();
        foreach ($manager->getListenersForEvent($hook) as $callback) {
            $component = $components[$callback] ?? '';
            [$type, $name] = array_pad(explode('_', $component, 2), 2, '');
            if ($type === 'certificateelement' && !array_key_exists($name, $enabled)) {
                continue;
            }
            call_user_func($callback, $hook);
        }
        return $hook->get_variables();
    }

    /**
     * Returns the listed variables grouped for a form's grouped select, each written as a text would write it.
     *
     * The labels are escaped and the group labels are not: core's grouped select prints an option's text as it is
     * given and escapes a group's label, which it prints in an attribute.
     *
     * @param variable[] $variables the variables
     * @return array plain group label => [written variable => escaped label]
     */
    public static function get_options(array $variables): array {
        $options = [];
        foreach ($variables as $variable) {
            if (!$variable->is_listed()) {
                continue;
            }
            $options[$variable->get_group()]['{{' . $variable->get_key() . '}}'] = s($variable->get_label());
        }
        return $options;
    }

    /**
     * Lists what a text writes between double braces that is not a known variable in an accepted format.
     *
     * Anything between double braces is checked, so a variable broken by markup (`{{user:<b>fullname</b>}}`),
     * a typo or a removed plugin's variable is reported instead of printing nothing. A variable template authors
     * may not choose (a custom field not visible on templates) is reported as unknown, as the element it comes from
     * does not offer it.
     *
     * @param string $text the text
     * @param variable[] $variables the known variables, keyed by their key
     * @return string[] the invalid ones, as written, without duplicates
     */
    public static function find_invalid(string $text, array $variables): array {
        $invalid = [];
        if (preg_match_all(self::BRACES_PATTERN, $text, $matches) === false) {
            // A text the pattern cannot read is refused whole, never taken for one without variables.
            return [self::UNREADABLE];
        }
        foreach ($matches[0] as $written) {
            if (
                !preg_match(self::TOKEN_PATTERN, $written, $parts)
                || $parts[0] !== $written
                || !isset($variables[$parts[1]])
                || !$variables[$parts[1]]->is_listed()
                || !$variables[$parts[1]]->accepts_format($parts[2] ?? '')
            ) {
                $invalid[$written] = $written;
            }
        }
        return array_values($invalid);
    }

    /**
     * Replaces every variable of an HTML text with its value, escaped for HTML.
     *
     * One pass: a value that itself reads like a variable is printed as it is, never read again.
     * An unknown variable prints nothing on an issued certificate and stays visible in a preview,
     * so its author sees it.
     *
     * A rich value ({@see variable::is_rich()}) prints with its formatting only when the caller gives what cleans
     * its HTML; without it, it prints as plain text like any other. A paragraph that holds only such a variable
     * gives way to the block the value is, as `<p><ul>` would leave an extra line; a styled one stays, as a `div`.
     *
     * @param string $html the HTML text
     * @param variable[] $variables the known variables, keyed by their key
     * @param \stdClass $user the user the certificate is for
     * @param \stdClass|null $issue the issue; in a preview, null or the unsaved issue the preview carries
     * @param bool $preview whether this is a preview
     * @param callable|null $cleaner reduces a rich value's HTML to what the caller prints
     * @return string the HTML with the values in place
     */
    public static function replace(
        string $html,
        array $variables,
        \stdClass $user,
        ?\stdClass $issue,
        bool $preview,
        ?callable $cleaner = null
    ): string {
        return preg_replace_callback(
            self::WRAPPED_PATTERN,
            function (array $parts) use ($variables, $user, $issue, $preview, $cleaner): string {
                [$open, $style, $key, $format, $close] = array_slice(array_pad($parts, 6, ''), 1);
                $variable = $variables[$key] ?? null;
                if ($variable === null) {
                    return $preview ? $parts[0] : $open . $close;
                }
                if ($cleaner === null || !$variable->is_rich()) {
                    return $open . self::escape($variable->resolve($user, $issue, $preview, $format)) . $close;
                }
                $value = $cleaner($variable->resolve_html($user, $issue, $preview));
                if ($open === '' || !preg_match('/^\s*<(div|ol|p|table|ul)\b/', $value)) {
                    return $open . $value . $close;
                }
                return $style === '' ? $value : '<div' . $style . '>' . $value . '</div>';
            },
            $html
        );
    }

    /**
     * Escapes a plain-text value for HTML, keeping its line breaks.
     *
     * @param string $value the plain text
     * @return string the HTML
     */
    public static function escape(string $value): string {
        return nl2br(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }

    /**
     * Turns a value core returns as HTML (a profile or custom field's display) into plain text.
     *
     * @param string $html the HTML
     * @return string the plain text, its line breaks kept
     */
    public static function plain_from_html(string $html): string {
        return trim(html_to_text($html, 0, false));
    }
}
