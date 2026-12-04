<?php
// This file is part of Moodle - http://moodle.org/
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
 * Finds where OMERO connections are already in use and records it.
 *
 * The 1.9.0 upgrade runs this once by itself. Run it by hand to see what
 * it would find first (--dry-run), or again later if content was added by
 * a route that records nothing (for example pasted in as raw HTML).
 *
 * @package    local_omeroembed
 * @copyright  2026 University of Glasgow MVLS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['help' => false, 'dry-run' => false], ['h' => 'help']);

if ($unrecognized) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognized)));
}
if ($options['help']) {
    echo "Finds every OMERO embed and hotspot question on the site and records which
connection each course uses, so those connections keep working there.

Options:
  --dry-run   Report what would be recorded, change nothing.
  -h, --help  Print this help.

Example:
  \$ sudo -u www-data /usr/bin/php local/omeroembed/cli/record_existing_use.php --dry-run
";
    exit(0);
}

$report = (new \local_omeroembed\existing_use_scanner())->run((bool) $options['dry-run']);

cli_writeln(($options['dry-run'] ? 'Dry run - nothing changed. ' : '') .
    "Uses found: {$report['found']}. " . ($options['dry-run'] ? 'Would record' : 'Recorded') . ": {$report['recorded']}. " .
    "Already recorded: {$report['already']}. Not recorded: " . count($report['skipped']) . '.');
foreach ($report['skipped'] as $line) {
    cli_writeln("  $line");
}
