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

namespace mod_booking;

use advanced_testcase;
use context_module;
use mod_booking\local\wizard\engine_component;
use mod_booking\local\wizard\options\skills\analyze_rules_skill;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * The list of rules names every rule by its own name and says when a rule of days fires.
 *
 * Wunderbyte-GmbH/Wunderbyte-GmbH#2894 (Praxissuite, row R1-a, thread 12614): asked whether participants get a
 * reminder before the date, the Wizard listed the rule as "Reagiere n Tage vor/nach einem bestimmten Datum". That is
 * the name of the rule type. The name the manager gave the rule ("Email reminder 2 days before course start") was
 * printed only when the type had no name, which never happens, and the number of days was not printed at all.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\analyze_rules_skill
 * @covers     \mod_booking\local\wizard\booking\support\booking_rules_agent_service
 */
final class wizard_analyze_rules_names_test extends advanced_testcase {
    /** @var int */
    private int $cmid;

    /** @var int */
    private int $contextid;

    protected function setUp(): void {
        parent::setUp();
        engine_component::ensure_engine_aliases();
        $this->resetAfterTest();
        $this->setAdminUser();

        global $PAGE;
        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'ai', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $this->cmid = (int)$booking->cmid;
        $this->contextid = (int)context_module::instance($this->cmid)->id;
        $PAGE->set_url('/mod/booking/view.php', ['id' => $this->cmid]);
    }

    /**
     * Store a rule in the context of the booking activity.
     *
     * @param string $name the name the manager gave the rule
     * @param string $rulename the rule type
     * @param array $ruledata
     */
    private function add_rule(string $name, string $rulename, array $ruledata): void {
        global $DB;
        $DB->insert_record('booking_rules', (object)[
            'contextid' => $this->contextid,
            'rulename' => $rulename,
            'rulejson' => json_encode([
                'name' => $name,
                'rulename' => $rulename,
                'ruledata' => $ruledata,
                'conditionname' => 'select_student_in_bo',
                'conditiondata' => ['borole' => '0'],
                'actionname' => 'send_mail',
                'actiondata' => ['subject' => 'Reminder', 'template' => 'Soon.', 'templateformat' => '1'],
            ]),
            'eventname' => '',
            'useastemplate' => 0,
            'isactive' => 1,
        ]);
    }

    /**
     * The line of the list that holds a text, or '' when no line does.
     *
     * @param string $needle
     * @return string
     */
    private function line_with(string $needle): string {
        global $USER;
        $result = (new analyze_rules_skill())->execute([], $this->contextid, (int)$USER->id);
        $this->assertSame('executed', (string)($result['status'] ?? ''), (string)($result['detail'] ?? ''));
        foreach (explode("\n", (string)$result['observation_full']) as $line) {
            if (strpos($line, $needle) !== false) {
                return $line;
            }
        }
        return '';
    }

    /**
     * A rule is listed by the name the manager gave it; the name of the rule type follows it.
     */
    public function test_a_rule_is_listed_by_its_own_name_then_its_type(): void {
        $name = 'Email reminder 2 days before course start';
        $this->add_rule($name, 'rule_daysbefore', ['days' => '3', 'datefield' => 'coursestarttime']);

        $line = $this->line_with('[active]');
        $type = get_string('ruledaysbefore', 'mod_booking');
        $this->assertStringContainsString($name, $line, 'the own name of the rule is in its line');
        $this->assertStringContainsString($type, $line, 'the name of the rule type stays in the line');
        $this->assertLessThan(strpos($line, $type), strpos($line, $name), 'the own name comes first: ' . $line);
    }

    /**
     * A rule of days says how many days before which date it fires; the number is the stored one, not one from the
     * name of the rule.
     */
    public function test_a_rule_of_days_says_when_it_fires(): void {
        $this->add_rule('Email reminder 2 days before course start', 'rule_daysbefore', [
            'days' => '3', 'datefield' => 'coursestarttime',
        ]);
        $line = $this->line_with('Email reminder');
        $this->assertStringContainsString('3 day(s) before', $line);
        $this->assertStringContainsString(get_string('ruleoptionfieldcoursestarttime', 'mod_booking'), $line);
    }

    /**
     * A negative number of days is after the date.
     */
    public function test_negative_days_are_after_the_date(): void {
        $this->add_rule('Thanks for coming', 'rule_daysbefore', ['days' => '-2', 'datefield' => 'courseendtime']);
        $line = $this->line_with('Thanks for coming');
        $this->assertStringContainsString('2 day(s) after', $line);
        $this->assertStringContainsString(get_string('ruleoptionfieldcourseendtime', 'mod_booking'), $line);
    }

    /**
     * Unchanged: a rule without a name of its own is listed by the name of its type, and a rule that does not run
     * on days gets no timing.
     */
    public function test_a_rule_without_a_name_or_without_days_is_listed_as_before(): void {
        $this->add_rule('', 'rule_daysbefore', ['days' => '1', 'datefield' => 'coursestarttime']);
        $line = $this->line_with('[active]');
        $this->assertStringStartsWith('[active] ' . get_string('ruledaysbefore', 'mod_booking'), $line);

        global $DB;
        $DB->delete_records('booking_rules');
        $this->add_rule('Welcome', 'rule_react_on_event', [
            'boevent' => '\\mod_booking\\event\\bookingoption_booked', 'condition' => '0', 'aftercompletion' => 0,
        ]);
        $line = $this->line_with('Welcome');
        $this->assertStringNotContainsString('timing:', $line);
        $this->assertStringNotContainsString('day(s) before', $line);
    }
}
