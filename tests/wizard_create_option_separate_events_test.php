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

use mod_booking\tests\booking_advanced_testcase;
use context_module;
use mod_booking\local\wizard\engine_component;
use mod_booking\local\wizard\options\skills\create_option_skill;
use mod_booking\local\wizard\options\skills\create_slotbooking_option_skill;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * A series of separately bookable events is one command that lists them; the list becomes one command per event.
 *
 * Until 03.12.2026 such a series went through planned steps: the first event as a command, the others as intents the
 * planner derived again one by one. In the full runs the later steps then repeated the first title, took a date of
 * another step or stopped at a duplicate of the option the same conversation had just created
 * (Wunderbyte-GmbH/Wunderbyte-GmbH#2762).
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\create_option_skill
 */
final class wizard_create_option_separate_events_test extends booking_advanced_testcase {
    /**
     * The five events of a working week as entries, with the given titles.
     *
     * @param string[] $titles One title per entry; '' leaves the title out.
     * @return array[]
     */
    private static function entries(array $titles): array {
        $entries = [];
        foreach (array_values($titles) as $i => $title) {
            $day = sprintf('2026-12-%02d', 7 + $i);
            $entry = ['coursestarttime' => $day . 'T10:00:00', 'courseendtime' => $day . 'T12:00:00'];
            if ($title !== '') {
                $entry['text'] = $title;
            }
            $entries[] = $entry;
        }
        return $entries;
    }

    /**
     * Every entry becomes the input of a command of its own: the shared values, its title and its one session.
     */
    public function test_a_list_becomes_one_input_per_event(): void {
        engine_component::ensure_engine_aliases();
        $skill = new create_option_skill();
        $inputs = $skill->expand_command_input([
            'text' => 'KI in Moodle',
            'maxanswers' => 20,
            'teacherquery' => 'Steiner',
            'outputlang' => 'de',
            // Values of a single option that the list replaces.
            'optiondates' => [['coursestarttime' => '2026-12-07T10:00:00', 'courseendtime' => '2026-12-07T12:00:00']],
            'coursestarttime' => '2026-12-07T10:00:00',
            'courseendtime' => '2026-12-07T12:00:00',
            'separate_options' => self::entries(['KI in Moodle 1', 'KI in Moodle 2', 'KI in Moodle 3']),
        ]);

        $this->assertCount(3, $inputs);
        foreach ($inputs as $i => $input) {
            $day = sprintf('2026-12-%02d', 7 + $i);
            $this->assertSame('KI in Moodle ' . ($i + 1), $input['text']);
            $this->assertSame(
                [['coursestarttime' => $day . 'T10:00:00', 'courseendtime' => $day . 'T12:00:00']],
                $input['optiondates']
            );
            $this->assertSame(20, $input['maxanswers']);
            $this->assertSame('Steiner', $input['teacherquery']);
            $this->assertSame('de', $input['outputlang']);
            $this->assertArrayNotHasKey('separate_options', $input);
            $this->assertArrayNotHasKey('coursestarttime', $input);
            $this->assertArrayNotHasKey('courseendtime', $input);
            // Each input is a command the skill accepts as it is.
            $this->assertTrue((bool)($skill->check_structure($input)['valid'] ?? false), json_encode($input));
        }
    }

    /**
     * Entries without a title take the name of the series and their place in it.
     */
    public function test_untitled_entries_are_numbered_from_the_series_name(): void {
        engine_component::ensure_engine_aliases();
        $skill = new create_option_skill();
        $inputs = $skill->expand_command_input([
            'text' => 'KI in Moodle',
            'separate_options' => self::entries(['', '', '', '', '']),
        ]);
        $this->assertSame(
            ['KI in Moodle 1', 'KI in Moodle 2', 'KI in Moodle 3', 'KI in Moodle 4', 'KI in Moodle 5'],
            array_column($inputs, 'text')
        );
        // Without a name for the series there is nothing to number.
        $this->assertSame([], $skill->expand_command_input(['separate_options' => self::entries(['', ''])]));
        // A list in which only some entries lack a title is not guessed at.
        $this->assertSame([], $skill->expand_command_input([
            'text' => 'KI in Moodle',
            'separate_options' => self::entries(['KI in Moodle 1', '']),
        ]));
    }

    /**
     * A list that cannot become commands stays one command, and the structure check says what is wrong with it.
     */
    public function test_a_list_with_a_problem_goes_back_with_a_hint(): void {
        engine_component::ensure_engine_aliases();
        $skill = new create_option_skill();

        // The same title five times (10 of 12 lists in run t45): the events could not be told apart.
        $sametitles = ['text' => 'KI in Moodle 1', 'separate_options' => self::entries(array_fill(0, 5, 'KI in Moodle 1'))];
        $this->assertSame([], $skill->expand_command_input($sametitles));
        $structure = $skill->check_structure($sametitles);
        $this->assertFalse((bool)$structure['valid']);
        $this->assertStringContainsString('same title', implode(' ', $structure['errors']));
        $this->assertStringContainsString('Keep separate_options', implode(' ', (array)($structure['repair'] ?? [])));
        // Titles that differ only in case are the same title.
        $this->assertSame([], $skill->expand_command_input([
            'separate_options' => self::entries(['Yoga', 'yoga']),
        ]));

        // An entry without its end.
        $incomplete = ['separate_options' => [['text' => 'A 1', 'coursestarttime' => '2026-12-07T10:00:00']]];
        $this->assertSame([], $skill->expand_command_input($incomplete));
        $structure = $skill->check_structure($incomplete);
        $this->assertFalse((bool)$structure['valid']);
        $this->assertStringContainsString('coursestarttime and courseendtime', implode(' ', $structure['errors']));

        // No list at all: the command is an ordinary one.
        $this->assertSame([], $skill->expand_command_input(['text' => 'A']));
        $this->assertSame([], $skill->expand_command_input(['text' => 'A', 'separate_options' => []]));
        $this->assertSame([], $skill->expand_command_input(['text' => 'A', 'separate_options' => 'Mon to Fri']));
    }

    /**
     * The list belongs to the general create skill: its schema offers the field, the siblings neither offer nor read it.
     */
    public function test_only_the_general_create_skill_takes_the_list(): void {
        engine_component::ensure_engine_aliases();
        $list = ['text' => 'A', 'separate_options' => self::entries(['A 1', 'A 2'])];

        $properties = (array)((new create_option_skill())->get_schema()['properties'] ?? []);
        $this->assertArrayHasKey('separate_options', $properties);
        // The constructor is shown 160 characters of a field: the text has to say it all within them.
        $this->assertLessThanOrEqual(160, \core_text::strlen((string)$properties['separate_options']['description']));
        $this->assertCount(2, (new create_option_skill())->expand_command_input($list));

        $slotskill = new create_slotbooking_option_skill();
        $this->assertArrayNotHasKey('separate_options', (array)($slotskill->get_schema()['properties'] ?? []));
        $this->assertSame([], $slotskill->expand_command_input($list));
    }

    /**
     * A new option with sessions on several days asks whether these are separate options; the answer settles it.
     */
    public function test_sessions_on_several_days_ask_one_option_or_one_each(): void {
        $this->resetAfterTest();
        engine_component::ensure_engine_aliases();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Series Test', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $contextid = (int)context_module::instance((int)$booking->cmid)->id;
        $adminid = (int)get_admin()->id;
        $monday = strtotime('next monday 10:00') + WEEKSECS;
        $sessions = [];
        foreach ([0, 1, 2] as $offset) {
            $start = $monday + $offset * DAYSECS;
            $sessions[] = [
                'coursestarttime' => date('Y-m-d\TH:i:s', $start),
                'courseendtime' => date('Y-m-d\TH:i:s', $start + 2 * HOURSECS),
            ];
        }
        $skill = new create_option_skill();

        // Three sessions on three days and nothing that says how they are booked: the user is asked.
        $command = ['text' => 'KI in Moodle', 'optiondates' => $sessions, 'outputlang' => 'en'];
        $dto = $skill->preflight($command, $contextid, $adminid);
        $issues = array_values(array_filter((array)$dto->issues, static fn($issue): bool => is_array($issue)));
        $codes = array_column($issues, 'code');
        $this->assertContains('OPTIONDATES_SEPARATE_OR_ONE_CHOICE', $codes, json_encode($dto->issues));
        $issue = $issues[(int)array_search('OPTIONDATES_SEPARATE_OR_ONE_CHOICE', $codes, true)];
        $this->assertSame('needs_clarification', (string)$issue['severity']);
        $this->assertSame(['separate_options', 'all_sessions'], array_column((array)$issue['candidates'], 'id'));
        $this->assertStringContainsString('3 sessions on different days', (string)$issue['user_question']);

        // The answer "one option with all of them" is the override; the option then keeps its three sessions.
        $dto = $skill->preflight([
            'text' => 'KI in Moodle',
            'optiondates' => $sessions,
            'override' => ['all_sessions'],
            'outputlang' => 'en',
        ], $contextid, $adminid);
        $this->assertNotContains(
            'OPTIONDATES_SEPARATE_OR_ONE_CHOICE',
            array_column(array_filter((array)$dto->issues, 'is_array'), 'code'),
            json_encode($dto->issues)
        );
        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));

        // One session, or two sessions on the same day, are one option without a question.
        $sameday = [
            'coursestarttime' => date('Y-m-d\TH:i:s', $monday + 4 * HOURSECS),
            'courseendtime' => date('Y-m-d\TH:i:s', $monday + 6 * HOURSECS),
        ];
        foreach ([[$sessions[0]], [$sessions[0], $sameday]] as $oneday) {
            $command = ['text' => 'KI in Moodle', 'optiondates' => $oneday, 'outputlang' => 'en'];
            $dto = $skill->preflight($command, $contextid, $adminid);
            $this->assertNotContains(
                'OPTIONDATES_SEPARATE_OR_ONE_CHOICE',
                array_column(array_filter((array)$dto->issues, 'is_array'), 'code'),
                json_encode($dto->issues)
            );
        }
    }

    /**
     * Of the commands of a listed series, the ones whose option exists with the same title and time are named.
     */
    public function test_listed_events_that_exist_already_are_named(): void {
        $this->resetAfterTest();
        engine_component::ensure_engine_aliases();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Existing Series', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $contextid = (int)context_module::instance((int)$booking->cmid)->id;
        $adminid = (int)get_admin()->id;
        $skill = new create_option_skill();
        $monday = strtotime('next monday 10:00') + WEEKSECS;
        $inputs = [];
        foreach ([0, 1, 2] as $i) {
            $start = $monday + $i * DAYSECS;
            $inputs[] = [
                'text' => 'Existing series ' . ($i + 1),
                'maxanswers' => 20,
                'optiondates' => [[
                    'coursestarttime' => date('Y-m-d\TH:i:s', $start),
                    'courseendtime' => date('Y-m-d\TH:i:s', $start + 2 * HOURSECS),
                ]],
            ];
        }
        // Nothing exists yet.
        $this->assertSame([], $skill->listed_commands_already_done($inputs, $contextid, $adminid));

        // The first event is created; it is then the one that exists already.
        $dto = $skill->preflight($inputs[0], $contextid, $adminid);
        $this->assertContains((string)$dto->status, ['pass', 'soft_block'], json_encode($dto->issues));
        $result = $skill->execute((array)$dto->preparedinput, $contextid, $adminid);
        $this->assertSame('executed', (string)($result['status'] ?? ''), (string)($result['detail'] ?? ''));
        $this->assertSame([0 => 'Existing series 1'], $skill->listed_commands_already_done($inputs, $contextid, $adminid));

        // A title that differs only in case is the same event, and it is named as the option writes it.
        $lowercase = $inputs;
        $lowercase[0]['text'] = 'existing SERIES 1';
        $this->assertSame([0 => 'Existing series 1'], $skill->listed_commands_already_done($lowercase, $contextid, $adminid));

        // The same title at another time is another event.
        $moved = $inputs;
        $moved[0]['optiondates'][0]['coursestarttime'] = date('Y-m-d\TH:i:s', $monday + 5 * DAYSECS);
        $moved[0]['optiondates'][0]['courseendtime'] = date('Y-m-d\TH:i:s', $monday + 5 * DAYSECS + 2 * HOURSECS);
        $this->assertSame([], $skill->listed_commands_already_done($moved, $contextid, $adminid));
        // Who answered the duplicate question wants the second option.
        $answered = $inputs;
        $answered[0]['override'] = ['duplicate_signature'];
        $this->assertSame([], $skill->listed_commands_already_done($answered, $contextid, $adminid));
        // A command that names another activity is not judged by the activity of the context.
        $elsewhere = $inputs;
        $elsewhere[0]['activityquery'] = 'Another activity';
        $this->assertSame([], $skill->listed_commands_already_done($elsewhere, $contextid, $adminid));
        // Outside a booking activity nothing is said.
        $coursecontextid = (int)\context_course::instance((int)$course->id)->id;
        $this->assertSame([], $skill->listed_commands_already_done($inputs, $coursecontextid, $adminid));
    }
}
