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
 * Strings for component 'certificateelement_digitalsignature', language 'en'.
 *
 * @package    certificateelement_digitalsignature
 * @copyright  2017 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['digitalsignature'] = 'Digital signature';
$string['errormultipleimages'] = 'You can only select one image (either uploaded or shared)';
$string['height'] = 'Height';
$string['height_help'] = 'Height of the element in mm. The value can be automatically calculated for uploaded/shared images if set to 0, otherwise it must be specified';
$string['pluginname'] = 'Digital signature';
$string['privacy:metadata'] = 'The Digital signature plugin does not store any personal data.';
$string['signaturecontactinfo'] = 'Signature contact info';
$string['signaturecurrent'] = 'Stored digital signature file';
$string['signaturelocation'] = 'Signature location';
$string['signaturename'] = 'Signature name';
$string['signaturepassword'] = 'Signature password';
$string['signaturepassword_help'] = 'The passphrase of the private key in the digital signature file, when the key has one.

* The passphrase is stored encrypted and is never shown again, so the field is always empty when the element is edited.
* Leave the field empty to keep the stored passphrase; type a new one to replace it.

**Example:** a signature file whose key was exported with the passphrase "Registrar 2026" needs "Registrar 2026" here once.

A key without a passphrase needs nothing here. To remove a stored passphrase, delete the element and add it again.';
$string['signaturereason'] = 'Signature reason';
$string['signatureremove'] = 'Remove the stored digital signature file';
$string['width'] = 'Width';
$string['width_help'] = 'Width of the element in mm. The value can be automatically calculated for uploaded/shared images if set to 0, otherwise it must be specified';
