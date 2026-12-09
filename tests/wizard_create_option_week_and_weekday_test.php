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
use mod_booking\local\wizard\booking\booking_skill_support;
use mod_booking\local\wizard\options\skills\create_option_skill;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * A weekday of a named week is written by the model as said and dated in code.
 *
 * "Naechste Woche ... an jedem Werktag von 10 bis 12h": counted over 428 stored constructions of that request,
 * the model dated 91 wrong, mostly the right five days shifted by one, and how often depended on the weekday
 * the request was sent (Thursday 8 of 216, Friday 19 of 25). Neither the weekday beside now_iso nor a rule
 * in the prompt cured it. With the form "<week>/<weekday> T<HH:MM:SS>" offered in the prompt the model used
 * it in 86 of 90 stored prompts sent again, and no date written that way was wrong
 * (Wunderbyte-GmbH/Wunderbyte-GmbH#2252).
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\booking\booking_skill_support::parse_datetime
 * @covers     \mod_booking\local\wizard\booking\booking_skill_support::resolve_week_and_weekday
 * @covers     \mod_booking\local\wizard\options\skills\create_option_skill
 */
final class wizard_create_option_week_and_weekday_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /**
     * Skip the entire case when the optional bookingextension_agent subplugin is absent.
     */
    public function setUp(): void {
        parent::setUp();
        $this->skip_without_agent_extension();
    }

    /**
     * The timezone parse_datetime() reads dates in.
     *
     * @return \DateTimeZone
     */
    private function site_timezone(): \DateTimeZone {
        $name = (string)(get_config('core', 'timezone') ?? '');
        if ($name === '' || $name === '99') {
            $name = date_default_timezone_get();
        }
        return new \DateTimeZone($name);
    }

    /**
     * Freezes the clock at a local date and time of the site.
     *
     * @param string $local e.g. "2026-12-07 10:42"
     */
    private function freeze_at(string $local): void {
        $this->mock_clock_with_frozen((new \DateTimeImmutable($local, $this->site_timezone()))->getTimestamp());
    }

    /**
     * A parsed value as a local date and time of the site.
     *
     * @param mixed $value
     * @return string "D Y-m-d H:i", or "false"
     */
    private function parsed($value): string {
        $ts = booking_skill_support::parse_datetime($value);
        if ($ts === false) {
            return 'false';
        }
        return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->site_timezone())->format('D Y-m-d H:i');
    }

    /**
     * The days a request can be sent on, with the Monday of the following week.
     *
     * @return array[]
     */
    public static function day_of_request_provider(): array {
        return [
            'Monday (the day 9 of 23 went wrong on 07.12.)' => ['2026-12-07 10:42', '2026-12-14'],
            'Tuesday' => ['2026-12-01 09:05', '2026-12-07'],
            'Wednesday' => ['2026-12-09 13:00', '2026-12-14'],
            'Thursday' => ['2026-12-03 10:22', '2026-12-07'],
            'Friday evening (19 of 25 went wrong on 27.11.)' => ['2026-11-27 19:10', '2026-11-30'],
            'Saturday' => ['2026-12-12 08:00', '2026-12-14'],
            'Sunday just before midnight' => ['2026-12-13 23:59', '2026-12-14'],
            'Monday at midnight' => ['2026-12-14 00:00', '2026-12-21'],
            'last week of the year' => ['2026-12-30 12:00', '2027-01-04'],
        ];
    }

    /**
     * "next/mon" to "next/fri" are Monday to Friday of the following week, whatever day the request is sent.
     *
     * @dataProvider day_of_request_provider
     * @param string $now Local date and time of the request.
     * @param string $monday The Monday of the following week.
     */
    public function test_working_days_of_next_week_on_every_day_of_request(string $now, string $monday): void {
        $this->resetAfterTest();
        $this->freeze_at($now);
        $first = new \DateTimeImmutable($monday, $this->site_timezone());
        foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $i => $day) {
            $want = $first->modify("+$i days");
            $this->assertSame($want->format('D Y-m-d') . ' 10:00', $this->parsed("next/$day T10:00:00"), "start, sent $now");
            $this->assertSame($want->format('D Y-m-d') . ' 12:00', $this->parsed("next/$day T12:00:00"), "end, sent $now");
        }
    }

    /**
     * The three weeks, the weekend and the spellings the form allows.
     */
    public function test_weeks_weekend_and_spellings(): void {
        $this->resetAfterTest();
        $this->freeze_at('2026-12-09 13:00');
        $this->assertSame('Mon 2026-12-07 08:30', $this->parsed('this/mon T08:30:00'));
        $this->assertSame('Wed 2026-12-09 18:00', $this->parsed('this/wed T18:00'));
        $this->assertSame('Sun 2026-12-13 09:00', $this->parsed('this/sun T09:00:00'));
        $this->assertSame('Sat 2026-12-19 09:00', $this->parsed('next/sat T09:00:00'));
        $this->assertSame('Tue 2026-12-22 14:15', $this->parsed('after-next/tue T14:15:00'));
        $this->assertSame('Mon 2026-12-14 10:00', $this->parsed('next/monday T10:00:00'));
        $this->assertSame('Mon 2026-12-14 10:00', $this->parsed('Next/Mon T10:00'));
        $this->assertSame('Mon 2026-12-14 10:00', $this->parsed('next/mon 10:00'));
        $this->assertSame('Mon 2026-12-14 10:00', $this->parsed(' next / mon T 10:00:00 '));
    }

    /**
     * What is not of the form is not read as it: no silent date.
     */
    public function test_other_values_are_not_read_as_the_form(): void {
        $this->resetAfterTest();
        $this->freeze_at('2026-12-09 13:00');
        foreach (['next/mon', 'next/mon T25:00:00', 'next/mon T10:75', 'next/foo T10:00:00', 'later/mon T10:00:00'] as $value) {
            $this->assertSame('false', $this->parsed($value), $value);
            $this->assertNull(booking_skill_support::resolve_week_and_weekday($value, $this->site_timezone()), $value);
        }
        // Calendar dates and timestamps are read as before.
        $this->assertSame('Mon 2026-12-14 10:00', $this->parsed('2026-12-14T10:00:00'));
        $this->assertNull(booking_skill_support::resolve_week_and_weekday('2026-12-14T10:00:00', $this->site_timezone()));
        $this->assertSame(1796913000, booking_skill_support::parse_datetime('1796913000'));
        $this->assertSame('false', $this->parsed('10:00'));
    }

    /**
     * The series as the model writes it on a Monday: five events, Monday to Friday of the following week.
     */
    public function test_series_written_with_the_form_is_dated_in_code(): void {
        $this->resetAfterTest();
        $this->freeze_at('2026-12-07 10:42');
        $entries = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $i => $day) {
            $entries[] = [
                'text' => 'KI in Moodle ' . ($i + 1),
                'coursestarttime' => "next/$day T10:00:00",
                'courseendtime' => "next/$day T12:00:00",
            ];
        }
        $input = ['maxanswers' => 20, 'teacherquery' => 'Berger', 'separate_options' => $entries];
        $skill = new create_option_skill();

        // The list becomes one command per event before anything is staged; each of them passes the structure check.
        $inputs = $skill->expand_command_input($input);
        $this->assertCount(5, $inputs);
        $days = [];
        foreach ($inputs as $one) {
            $structure = $skill->check_structure($one);
            $this->assertTrue($structure['valid'], json_encode($structure['errors'] ?? []));
            // The date is fixed here: what is staged, shown on the card and executed is the calendar date.
            $this->assertMatchesRegularExpression('/^2026-12-1\dT10:00:00$/', $one['optiondates'][0]['coursestarttime']);
            $this->assertMatchesRegularExpression('/^2026-12-1\dT12:00:00$/', $one['optiondates'][0]['courseendtime']);
            $normalized = booking_skill_support::normalize_temporal_input($one);
            $session = $normalized['optiondates'][0];
            $this->assertIsInt($session['coursestarttime']);
            $this->assertIsInt($session['courseendtime']);
            $start = (new \DateTimeImmutable('@' . $session['coursestarttime']))->setTimezone($this->site_timezone());
            $end = (new \DateTimeImmutable('@' . $session['courseendtime']))->setTimezone($this->site_timezone());
            $days[] = $start->format('D Y-m-d H:i') . ' to ' . $end->format('Y-m-d H:i');
        }
        $this->assertSame([
            'Mon 2026-12-14 10:00 to 2026-12-14 12:00',
            'Tue 2026-12-15 10:00 to 2026-12-15 12:00',
            'Wed 2026-12-16 10:00 to 2026-12-16 12:00',
            'Thu 2026-12-17 10:00 to 2026-12-17 12:00',
            'Fri 2026-12-18 10:00 to 2026-12-18 12:00',
        ], $days);
    }

    /**
     * A single event: the command comes back once with the date fixed, and the card names the day.
     *
     * Read again at the moment of the confirmation, "next/mon" could be another Monday than the one on the card.
     */
    public function test_single_event_is_fixed_before_the_card(): void {
        $this->resetAfterTest();
        $this->freeze_at('2026-11-27 19:10');
        $skill = new create_option_skill();
        $input = ['text' => 'Yoga', 'coursestarttime' => 'next/thu T18:00:00', 'courseendtime' => 'next/thu T19:30:00'];

        $inputs = $skill->expand_command_input($input);
        $this->assertCount(1, $inputs);
        $this->assertSame('2026-12-03T18:00:00', $inputs[0]['coursestarttime']);
        $this->assertSame('2026-12-03T19:30:00', $inputs[0]['courseendtime']);
        $this->assertSame('Yoga', $inputs[0]['text']);

        // Confirmed three days later, in the following week: still the Thursday the card showed.
        $this->freeze_at('2026-11-30 08:00');
        $this->assertSame('Thu 2026-12-03 18:00', $this->parsed($inputs[0]['coursestarttime']));
        $this->assertSame('Thu 2026-12-10 18:00', $this->parsed($input['coursestarttime']));

        // A command with calendar dates is left as it is.
        $this->assertSame([], $skill->expand_command_input(['text' => 'Yoga', 'coursestarttime' => '2026-12-03T18:00:00']));
        $this->assertSame([], $skill->expand_command_input(['text' => 'Yoga']));

        // The card: with the date fixed it names the day; the form itself it could not read.
        $sessions = [
            'text' => 'Yoga',
            'optiondates' => [['coursestarttime' => 'next/thu T18:00:00', 'courseendtime' => 'next/thu T19:30:00']],
        ];
        $this->freeze_at('2026-11-27 19:10');
        $fixed = $skill->expand_command_input($sessions);
        $this->assertCount(1, $fixed);
        $card = json_encode(
            \mod_booking\local\wizard\options\skills\option_preview_builder::create_descriptor($fixed[0]),
            JSON_UNESCAPED_UNICODE
        );
        $this->assertStringContainsString('Thursday, 3 December 2026', $card);
    }

    /**
     * The contract tells the constructor the form; without that line the model calculates the date itself.
     */
    public function test_contract_names_the_form(): void {
        $this->resetAfterTest();
        $contract = json_encode((new create_option_skill())->get_contextual_prompt_packs(), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('<week>/<weekday> T<HH:MM:SS>', $contract);
        $this->assertStringContainsString('next/mon T10:00:00', $contract);
        $this->assertStringContainsString('do not calculate the date', $contract);
    }
}
