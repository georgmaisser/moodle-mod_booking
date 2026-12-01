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
use mod_booking\local\wizard\options\skills\option_preview_builder;

/**
 * The card of a new booking option names the dates of its sessions, not only how many there are.
 *
 * Wunderbyte-GmbH/Wunderbyte-GmbH#2907: with the description of the command as the text of a card, a new option whose
 * date stands in the list of sessions showed "Termine: 1 Termin(e)" and no date anywhere beside the buttons; the date
 * had been in the model's sentence only (Praxissuite run m7, rows B1 and B7).
 *
 * @package    mod_booking
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_booking\local\wizard\options\skills\option_preview_builder
 */
final class wizard_option_card_session_dates_test extends advanced_testcase {
    use \mod_booking\tests\agent_extension_test_trait;

    /**
     * Skip without the agent extension.
     */
    public function setUp(): void {
        parent::setUp();
        $this->skip_without_agent_extension();
        $this->resetAfterTest();
    }

    /**
     * The value of the sessions row on the card of a create command.
     *
     * @param array $optiondates
     * @return string|null Null when the card has no such row.
     */
    private function sessions_row(array $optiondates): ?string {
        $descriptor = option_preview_builder::create_descriptor(['text' => 'KI in Moodle 1', 'optiondates' => $optiondates]);
        $label = get_string('previewlabel_sessions', 'booking');
        foreach ((array)($descriptor['rows'] ?? []) as $row) {
            if ((string)($row['label'] ?? '') === $label) {
                return (string)$row['value'];
            }
        }
        return null;
    }

    /**
     * A session as the card writes it: the start with its day, the end as a time when it is on the same day.
     *
     * @param string $start
     * @param string $end
     * @param bool $sameday
     * @return string
     */
    private function session_text(string $start, string $end, bool $sameday = true): string {
        return userdate(strtotime($start), get_string('strftimedaydatetime', 'langconfig')) . ' – '
            . userdate(strtotime($end), get_string($sameday ? 'strftimetime' : 'strftimedaydatetime', 'langconfig'));
    }

    /**
     * Every session is listed with its date.
     */
    public function test_sessions_are_listed_with_their_dates(): void {
        $value = $this->sessions_row([
            ['coursestarttime' => '2046-12-03T10:00:00', 'courseendtime' => '2046-12-03T12:00:00'],
            ['coursestarttime' => '2046-12-04T10:00:00', 'courseendtime' => '2046-12-04T12:00:00'],
        ]);

        $this->assertSame(get_string('previewvalue_sessions_list', 'booking', (object)[
            'count' => 2,
            'list' => $this->session_text('2046-12-03T10:00:00', '2046-12-03T12:00:00') . '; '
                . $this->session_text('2046-12-04T10:00:00', '2046-12-04T12:00:00'),
        ]), $value);
    }

    /**
     * A session that ends on another day names that day.
     */
    public function test_an_end_on_another_day_is_named_with_its_day(): void {
        $value = $this->sessions_row([
            ['coursestarttime' => '2046-12-03T22:00:00', 'courseendtime' => '2046-12-04T02:00:00'],
        ]);

        $this->assertStringContainsString($this->session_text('2046-12-03T22:00:00', '2046-12-04T02:00:00', false), $value);
    }

    /**
     * A long list names its first five sessions and says that there are more.
     */
    public function test_a_long_list_is_cut_after_five(): void {
        $dates = [];
        for ($day = 3; $day <= 9; $day++) {
            $dates[] = ['coursestarttime' => "2046-12-0{$day}T10:00:00", 'courseendtime' => "2046-12-0{$day}T12:00:00"];
        }

        $value = $this->sessions_row($dates);

        $this->assertStringStartsWith('7 ', $value);
        $this->assertStringContainsString($this->session_text('2046-12-07T10:00:00', '2046-12-07T12:00:00'), $value);
        $this->assertStringNotContainsString($this->session_text('2046-12-08T10:00:00', '2046-12-08T12:00:00'), $value);
        $this->assertStringEndsWith('; …', $value);
    }

    /**
     * Sessions without a date that can be read stay a count, and an empty list keeps its warning.
     */
    public function test_without_a_readable_date_the_count_stays(): void {
        $this->assertSame(
            get_string('previewvalue_sessions', 'booking', 2),
            $this->sessions_row([['coursestarttime' => ''], ['coursestarttime' => null]])
        );
        $this->assertSame(get_string('previewvalue_sessions_none', 'booking'), $this->sessions_row([]));
    }

    /**
     * The new string exists in German and in English.
     */
    public function test_the_string_exists_in_both_languages(): void {
        global $CFG;
        // Read from the files: the test site has no German language pack, the string manager would answer in English.
        $texts = [];
        foreach (['en', 'de'] as $lang) {
            $string = [];
            include($CFG->dirroot . '/mod/booking/lang/' . $lang . '/booking.php');
            $this->assertArrayHasKey('previewvalue_sessions_list', $string, $lang);
            $this->assertStringContainsString('{$a->count}', (string)$string['previewvalue_sessions_list'], $lang);
            $this->assertStringContainsString('{$a->list}', (string)$string['previewvalue_sessions_list'], $lang);
            $texts[$lang] = (string)$string['previewvalue_sessions_list'];
        }
        $this->assertNotSame($texts['en'], $texts['de']);
    }
}
