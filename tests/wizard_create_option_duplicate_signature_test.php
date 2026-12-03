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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * The question "same title and same time" of create_option has an answer the model can give.
 *
 * Praxissuite row B6-b (Wunderbyte-GmbH/Wunderbyte-GmbH#2885, threads 12774 and 14000): the same request was sent a
 * second time, the skill asked first about the title and then about the time, and after "ja" the model set the override
 * token duplicate_title, the only one its contract named. The second question came again and again (20 to 23 times per
 * run of the suite, the reply got through in 3 of 11). It got through by chance when the model had written the date into
 * the list of sessions, which the check did not read, and an exact duplicate was created without the question.
 *
 * Now the skill asks one question when title and time are both the same, the token duplicate_signature answers it and
 * is named in the contract, and the check reads the list of sessions as well.
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\create_option_skill
 */
final class wizard_create_option_duplicate_signature_test extends booking_advanced_testcase {
    /** @var int Course-module id of the test instance. */
    private int $cmid = 0;

    /** @var int Module context id of the test instance. */
    private int $contextid = 0;

    /** @var int Id of the option that exists before each test. */
    private int $existingid = 0;

    /**
     * Setup: a booking instance with one option, created through the skill itself.
     */
    protected function setUp(): void {
        parent::setUp();
        engine_component::ensure_engine_aliases();
        $this->resetAfterTest();
        $this->setAdminUser();
        global $PAGE, $USER;
        $course = $this->getDataGenerator()->create_course();
        $booking = $this->getDataGenerator()->create_module('booking', [
            'course' => $course->id, 'name' => 'Duplicate Test', 'eventtype' => 'Webinar', 'bookingmanager' => 'admin',
        ]);
        $this->cmid = (int)$booking->cmid;
        $this->contextid = (int)context_module::instance($this->cmid)->id;
        $PAGE->set_url('/mod/booking/view.php', ['id' => $this->cmid]);

        $skill = new create_option_skill();
        $dto = $skill->preflight($this->command(), $this->contextid, (int)$USER->id);
        $this->assertSame('pass', (string)$dto->status, json_encode($dto->issues));
        $result = $skill->execute((array)$dto->preparedinput, $this->contextid, (int)$USER->id);
        $this->assertSame('executed', (string)($result['status'] ?? ''), (string)($result['detail'] ?? ''));
        $this->existingid = (int)$result['resultid'];
    }

    /**
     * The request as the constructor writes it, with the date in the two fields of the option.
     *
     * @param array $extra Fields that are added or replace a default.
     * @return array
     */
    private function command(array $extra = []): array {
        return $extra + [
            'text' => 'Präsentation Agent',
            'coursestarttime' => '2046-12-03T15:30:00',
            'courseendtime' => '2046-12-03T16:30:00',
            'maxanswers' => 10,
        ];
    }

    /**
     * The same request with the date in the list of sessions, as the contract of the skill asks for dated sessions.
     *
     * @param array $extra Fields that are added or replace a default.
     * @return array
     */
    private function command_with_session_list(array $extra = []): array {
        return $extra + [
            'text' => 'Präsentation Agent',
            'optiondates' => [['coursestarttime' => '2046-12-03T15:30:00', 'courseendtime' => '2046-12-03T16:30:00']],
            'maxanswers' => 10,
        ];
    }

    /**
     * Preflight of a command as the current user.
     *
     * @param array $input
     * @return object Preflight result.
     */
    private function preflight(array $input): object {
        global $USER;
        return (new create_option_skill())->preflight($input, $this->contextid, (int)$USER->id);
    }

    /**
     * Issue codes of a preflight result.
     *
     * @param object $dto Preflight result.
     * @return string[]
     */
    private function codes(object $dto): array {
        return array_map(static fn($issue) => (string)($issue['code'] ?? ''), json_decode(json_encode($dto->issues), true) ?: []);
    }

    /**
     * Same title and same time is one decision, so it is one question, in the language of the user.
     */
    public function test_same_title_and_time_is_one_question(): void {
        $dto = $this->preflight($this->command());

        $this->assertSame(['DUPLICATE_SIGNATURE_CONFIRM_REQUIRED'], $this->codes($dto), json_encode($dto->issues));
        $this->assertNotSame('pass', (string)$dto->status);
        $issue = json_decode(json_encode($dto->issues), true)[0];
        $this->assertSame('needs_confirmation', (string)$issue['severity']);
        $this->assertSame(
            get_string('agent_booking_create_option_duplicate_signature_question', 'booking', $this->existingid),
            (string)$issue['user_question']
        );
    }

    /**
     * The token of that question answers it alone: the command passes and nothing asks about the title after it.
     */
    public function test_the_signature_token_answers_the_question(): void {
        $dto = $this->preflight($this->command(['override' => ['duplicate_signature']]));

        $this->assertSame([], $this->codes($dto), json_encode($dto->issues));
        $this->assertSame('pass', (string)$dto->status);
    }

    /**
     * The check keeps its purpose: a yes to "same title" given earlier does not cover an exact repeat.
     */
    public function test_the_title_token_does_not_answer_it(): void {
        $dto = $this->preflight($this->command(['override' => ['duplicate_title']]));

        $this->assertSame(['DUPLICATE_SIGNATURE_CONFIRM_REQUIRED'], $this->codes($dto), json_encode($dto->issues));
        $this->assertNotSame('pass', (string)$dto->status);
    }

    /**
     * The date in the list of sessions is the same date: the question comes there too, with and without the title token.
     */
    public function test_a_date_in_the_session_list_is_checked_too(): void {
        $plain = $this->preflight($this->command_with_session_list());
        $this->assertSame(['DUPLICATE_SIGNATURE_CONFIRM_REQUIRED'], $this->codes($plain), json_encode($plain->issues));

        $withtitle = $this->preflight($this->command_with_session_list(['override' => ['duplicate_title']]));
        $this->assertSame(['DUPLICATE_SIGNATURE_CONFIRM_REQUIRED'], $this->codes($withtitle), json_encode($withtitle->issues));

        $answered = $this->preflight($this->command_with_session_list(['override' => ['duplicate_signature']]));
        $this->assertSame([], $this->codes($answered), json_encode($answered->issues));
        $this->assertSame('pass', (string)$answered->status);
    }

    /**
     * Same title at another time stays what it was: the question about the title on a card, with the command kept.
     */
    public function test_same_title_at_another_time_stays_the_title_question(): void {
        $other = ['coursestarttime' => '2046-12-04T15:30:00', 'courseendtime' => '2046-12-04T16:30:00'];
        $dto = $this->preflight($this->command($other));
        $this->assertSame(['DUPLICATE_TITLE_CONFIRM_REQUIRED'], $this->codes($dto), json_encode($dto->issues));
        $this->assertSame('soft_block', (string)$dto->status);
        $this->assertSame('Präsentation Agent', (string)((array)$dto->preparedinput)['text']);

        // A list of two sessions that begins at the same moment but ends later is another event as well. The two
        // days are one option (all_sessions): without that word the skill first asks whether they are two
        // options (#2762).
        $twosessions = $this->preflight($this->command_with_session_list([
            'optiondates' => [
                ['coursestarttime' => '2046-12-03T15:30:00', 'courseendtime' => '2046-12-03T16:30:00'],
                ['coursestarttime' => '2046-12-04T15:30:00', 'courseendtime' => '2046-12-04T16:30:00'],
            ],
            'override' => ['all_sessions'],
        ]));
        $this->assertSame(['DUPLICATE_TITLE_CONFIRM_REQUIRED'], $this->codes($twosessions), json_encode($twosessions->issues));
    }

    /**
     * The model can only set a token it has been told: the field and the list of known tokens name it.
     */
    public function test_the_contract_names_the_token(): void {
        $skill = new create_option_skill();
        $properties = (array)($skill->get_schema()['properties'] ?? []);
        $this->assertStringContainsString('duplicate_signature', (string)($properties['override']['description'] ?? ''));
        $this->assertStringContainsString('duplicate_signature', json_encode($skill->get_contextual_prompt_packs()));
        // The model takes the token from the list of exceptions a user can confirm (run t27, thread 14425: with the
        // token named in the two places above but only the entry for the title in this list, it built duplicate_title).
        $triggers = array_column($skill->get_message_triggers(), 'description', 'id');
        $this->assertArrayHasKey('mod_booking.force_create_duplicate_signature', $triggers);
        $this->assertStringContainsString(
            'duplicate_signature',
            (string)$triggers['mod_booking.force_create_duplicate_signature']
        );
    }

    /**
     * The question exists in German and in English and carries the id of the option that exists.
     */
    public function test_the_question_is_a_lang_string_in_both_languages(): void {
        global $CFG;
        $keys = [
            'agent_booking_create_option_duplicate_signature_exists',
            'agent_booking_create_option_duplicate_signature_question',
        ];
        // Read from the files: the test site has no German language pack, the string manager would answer in English.
        $questions = [];
        foreach (['en', 'de'] as $lang) {
            $string = [];
            include($CFG->dirroot . '/mod/booking/lang/' . $lang . '/booking.php');
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $string, $lang);
                $this->assertStringContainsString('{$a}', (string)$string[$key], $lang . ' ' . $key);
            }
            $questions[$lang] = (string)$string[$keys[1]];
        }
        $this->assertNotSame($questions['en'], $questions['de']);
    }
}
