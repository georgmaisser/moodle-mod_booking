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
use context_system;
use stdClass;
use mod_booking\local\wizard\options\skills\diagnose_booking_issue_skill;

/**
 * A mail question about a person AND a named option names what keeps any mail from the person, before what the
 * option does (Wunderbyte-GmbH#2894). Asked in a conversation about an option, "Warum bekommt sie keine E-Mails?"
 * was answered with "not booked, option invisible" for a person whose account takes no e-mail; the same question
 * without an option was answered by the person-level notification check (Wunderbyte-GmbH#2674).
 *
 * @package    mod_booking
 * @category   test
 * @covers     \mod_booking\local\wizard\options\skills\diagnose_booking_issue_skill
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class wizard_diagnose_booking_issue_person_mail_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /** The row of the person-level check for an account that has all e-mail switched off. */
    private const BLOCKER = 'User disabled all e-mail';

    /**
     * Skip the entire case when the optional bookingextension_agent subplugin is absent.
     */
    public function setUp(): void {
        parent::setUp();
        $this->skip_without_agent_extension();
        $this->resetAfterTest();
        singleton_service::destroy_instance();
        \cache_helper::purge_all();
    }

    /**
     * A booking instance with one option, a student, a manager who is no site admin, and an editing teacher.
     *
     * @param int $emailstop Whether the student has switched all e-mail off.
     * @return array{0:stdClass,1:stdClass,2:stdClass,3:stdClass} [booking, student, manager, teacher]
     */
    private function setup_booking(int $emailstop): array {
        global $DB;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user([
            'emailstop' => $emailstop,
            'email' => 'nomail.student@example.com',
        ]);
        $manager = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $booking = $this->getDataGenerator()->create_module('booking', ['course' => $course->id, 'name' => 'Mail booking']);
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->getDataGenerator()->role_assign(
            (int)$DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST),
            $manager->id,
            context_system::instance()->id
        );
        $gen = self::getDataGenerator()->get_plugin_generator('mod_booking');
        $gen->create_option((object)[
            'bookingid' => $booking->id,
            'text' => 'Mail option',
            'chooseorcreatecourse' => 0,
            'maxanswers' => 5,
        ]);
        return [$booking, $student, $manager, $teacher];
    }

    /**
     * Preflight and execute of the diagnosis for the student and the option, asked by the given user.
     *
     * @param stdClass $booking
     * @param stdClass $student
     * @param stdClass $asker
     * @param array $input Fields on top of the question, the option and the person.
     * @return array The result of execute().
     */
    private function diagnose(stdClass $booking, stdClass $student, stdClass $asker, array $input): array {
        $this->setUser($asker);
        $contextid = (int)context_module::instance($booking->cmid)->id;
        $skill = new diagnose_booking_issue_skill();
        $dto = $skill->preflight(
            $input + [
                'question' => 'Warum bekommt sie keine E-Mails?',
                'optionquery' => 'Mail option',
                'targetuserid' => (int)$student->id,
            ],
            $contextid,
            (int)$asker->id
        );
        $this->assertSame('pass', $dto->to_array()['status'], json_encode($dto->issues));
        $result = $skill->execute((array)$dto->preparedinput, $contextid, (int)$asker->id);
        $this->assertSame('executed', $result['status'], (string)($result['detail'] ?? ''));
        $this->assertStringContainsString('Diagnosis for option "Mail option"', (string)$result['observation_full']);
        return $result;
    }

    /**
     * The checks of the rows of the checklist.
     *
     * @param array $result
     * @return string[]
     */
    private function checks(array $result): array {
        return array_map(static fn(array $row): string => (string)($row['check'] ?? ''), (array)$result['checklist_rows']);
    }

    /**
     * A mail question with the option named: the finding that the account takes no e-mail stands among the
     * findings, before the booking status of the person, and in the checklist. The address is not carried along.
     */
    public function test_mail_question_with_option_names_what_blocks_the_person(): void {
        [$booking, $student, $manager] = $this->setup_booking(1);

        $result = $this->diagnose($booking, $student, $manager, ['issue' => 'missing_email']);

        $text = (string)$result['observation_full'];
        $this->assertStringContainsString(self::BLOCKER, $text);
        $this->assertStringContainsString(
            get_string('agent_booking_diagnose_reason_person_mail_blocker', 'booking', (object)[
                'check' => self::BLOCKER,
                'finding' => 'The account has "do not receive e-mail" set (emailstop).',
            ]),
            $text
        );
        $notbooked = get_string('agent_booking_diagnose_reason_missing_email_not_booked_other', 'booking');
        $this->assertStringContainsString($notbooked, $text);
        $this->assertLessThan(strpos($text, $notbooked), strpos($text, self::BLOCKER));
        $this->assertContains(self::BLOCKER, $this->checks($result));
        $this->assertStringNotContainsString('nomail.student@example.com', $text);
        $this->assertSame([(int)$student->id], $result['observation_persons']);
    }

    /**
     * An account that takes e-mail: the diagnosis of the option is what it was, no line and no row is added.
     */
    public function test_no_blocker_adds_nothing(): void {
        [$booking, $student, $manager] = $this->setup_booking(0);

        $result = $this->diagnose($booking, $student, $manager, ['issue' => 'missing_email']);

        $this->assertStringNotContainsString(self::BLOCKER, (string)$result['observation_full']);
        $this->assertStringNotContainsString('No user-level e-mail blocker found', (string)$result['observation_full']);
        $this->assertNotContains(self::BLOCKER, $this->checks($result));
        $this->assertNotContains('No user-level e-mail blocker found', $this->checks($result));
        $this->assertNotContains('Actual delivery cannot be verified', $this->checks($result));
    }

    /**
     * Another question than mail, and a diagnosis without an issue (all checks): the person-level check is not
     * consulted, the findings carry no word on the account's e-mail.
     *
     * @dataProvider other_issue_provider
     * @param array $input
     */
    public function test_other_questions_stay_as_they_are(array $input): void {
        [$booking, $student, $manager] = $this->setup_booking(1);

        $result = $this->diagnose($booking, $student, $manager, $input);

        $this->assertStringNotContainsString(self::BLOCKER, (string)$result['observation_full']);
        $this->assertNotContains(self::BLOCKER, $this->checks($result));
    }

    /**
     * Inputs that are no question about mail.
     *
     * @return array
     */
    public static function other_issue_provider(): array {
        return [
            'cannot book' => [['issue' => 'cannot_book']],
            'booking status' => [['issue' => 'booking_status']],
            'no issue, all checks' => [[]],
        ];
    }

    /**
     * Who may diagnose bookings of others in the activity but may not see another person's notification state
     * (the rule of the person-level check) gets the diagnosis of the option without the finding on the account.
     */
    public function test_asker_without_the_right_to_see_the_account_gets_the_option_part_only(): void {
        [$booking, $student, $manager, $teacher] = $this->setup_booking(1);

        $result = $this->diagnose($booking, $student, $teacher, ['issue' => 'missing_email']);

        $this->assertStringNotContainsString(self::BLOCKER, (string)$result['observation_full']);
        $this->assertNotContains(self::BLOCKER, $this->checks($result));
    }

    /**
     * The line exists in English and in German, with both placeholders.
     */
    public function test_line_exists_in_english_and_german(): void {
        global $CFG;
        foreach (['en', 'de'] as $lang) {
            $string = [];
            include($CFG->dirroot . '/mod/booking/lang/' . $lang . '/booking.php');
            $line = (string)($string['agent_booking_diagnose_reason_person_mail_blocker'] ?? '');
            $this->assertStringContainsString('{$a->check}', $line, $lang);
            $this->assertStringContainsString('{$a->finding}', $line, $lang);
        }
    }
}
