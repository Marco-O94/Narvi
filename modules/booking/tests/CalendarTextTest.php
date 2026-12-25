<?php

namespace Narvi\Booking\Tests;

use App\FetchRefused;
use Carbon\CarbonImmutable;
use Narvi\Booking\Calendars\Busy;
use Narvi\Booking\Calendars\CalendarText;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Files in the shape that other sites are known to write, read in Rome from 2027-03-01 on.
 */
class CalendarTextTest extends TestCase
{
    public const string AIRBNB = <<<'ICS'
        BEGIN:VCALENDAR
        PRODID;X-RICAL-TZSOURCE=TZINFO:-//Airbnb Inc//Hosting Calendar 1.0//EN
        CALSCALE:GREGORIAN
        VERSION:2.0
        BEGIN:VEVENT
        DTEND;VALUE=DATE:20270624
        DTSTART;VALUE=DATE:20270620
        UID:1418fb94e984-a1b2c3d4e5f60718293a4b5c6d7e8f90@airbnb.com
        DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/de
         tails/HMABCDEFGH\nPhone Number (Last 4 Digits): 1234
        SUMMARY:Reserved
        END:VEVENT
        BEGIN:VEVENT
        DTEND;VALUE=DATE:20270702
        DTSTART;VALUE=DATE:20270701
        UID:7f662ec65913-0123456789abcdef0123456789abcdef@airbnb.com
        SUMMARY:Airbnb (Not available)
        END:VEVENT
        END:VCALENDAR
        ICS;

    public const string BOOKING = <<<'ICS'
        BEGIN:VCALENDAR
        VERSION:2.0
        PRODID:-//Booking.com//Booking Calendar 1.0//EN
        CALSCALE:GREGORIAN
        METHOD:PUBLISH
        BEGIN:VEVENT
        DTSTART;VALUE=DATE:20270710
        DTEND;VALUE=DATE:20270712
        UID:0123456789abcdef0123456789abcdef@booking.com
        SUMMARY:CLOSED - Not available
        END:VEVENT
        END:VCALENDAR
        ICS;

    private const string GOOGLE = <<<'ICS'
        BEGIN:VCALENDAR
        PRODID:-//Google Inc//Google Calendar 70.9054//EN
        VERSION:2.0
        CALSCALE:GREGORIAN
        METHOD:PUBLISH
        X-WR-CALNAME:Anna
        X-WR-TIMEZONE:Europe/Rome
        BEGIN:VTIMEZONE
        TZID:Europe/Rome
        X-LIC-LOCATION:Europe/Rome
        BEGIN:DAYLIGHT
        TZOFFSETFROM:+0100
        TZOFFSETTO:+0200
        TZNAME:CEST
        DTSTART:19700329T020000
        RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
        END:DAYLIGHT
        END:VTIMEZONE
        BEGIN:VEVENT
        DTSTART;TZID=Europe/Rome:20270322T090000
        DTEND;TZID=Europe/Rome:20270322T100000
        RRULE:FREQ=WEEKLY;WKST=MO;UNTIL=20270419T215959Z;BYDAY=MO
        EXDATE;TZID=Europe/Rome:20270405T090000
        DTSTAMP:20270301T080000Z
        UID:weekly@google.com
        SEQUENCE:1
        STATUS:CONFIRMED
        SUMMARY:Team
        TRANSP:OPAQUE
        BEGIN:VALARM
        ACTION:DISPLAY
        TRIGGER:-P0DT0H10M0S
        DURATION:PT5M
        END:VALARM
        END:VEVENT
        BEGIN:VEVENT
        DTSTART;TZID=Europe/Rome:20270413T150000
        DTEND;TZID=Europe/Rome:20270413T160000
        DTSTAMP:20270301T080000Z
        UID:weekly@google.com
        RECURRENCE-ID;TZID=Europe/Rome:20270412T090000
        SEQUENCE:1
        STATUS:CONFIRMED
        TRANSP:OPAQUE
        END:VEVENT
        BEGIN:VEVENT
        DTSTART:20270502T120000Z
        DTEND:20270502T130000Z
        UID:once@google.com
        STATUS:CONFIRMED
        END:VEVENT
        BEGIN:VEVENT
        DTSTART;VALUE=DATE:20270601
        DTEND;VALUE=DATE:20270602
        UID:birthday@google.com
        TRANSP:TRANSPARENT
        END:VEVENT
        BEGIN:VEVENT
        DTSTART;VALUE=DATE:20270603
        DTEND;VALUE=DATE:20270604
        UID:off@google.com
        STATUS:CANCELLED
        END:VEVENT
        END:VCALENDAR
        ICS;

    private static function read(string $text): Busy
    {
        return CalendarText::read(str_replace("\n", "\r\n", $text), 'Europe/Rome', '@1.narvi.example.com', CarbonImmutable::parse('2027-03-01 10:00', 'UTC'), CarbonImmutable::parse('2030-03-01', 'UTC'), 2000);
    }

    /**
     * @param  string  ...$events  the lines of each
     */
    private static function of(string ...$events): Busy
    {
        return self::read("BEGIN:VCALENDAR\nVERSION:2.0\n".implode('', array_map(fn (string $lines, int|string $index): string => "BEGIN:VEVENT\n".(str_contains($lines, 'UID:') ? '' : "UID:$index\n")."$lines\nEND:VEVENT\n", $events, array_keys($events))).'END:VCALENDAR');
    }

    /**
     * @return list<string> in UTC, such as "2027-03-22 08:00 09:00"
     */
    private static function times(Busy $busy): array
    {
        return array_map(fn (array $one): string => gmdate('Y-m-d H:i', $one[0]).gmdate(' H:i', $one[1]), $busy->times);
    }

    public function test_the_files_of_the_portals_are_whole_days(): void
    {
        $this->assertEquals(new Busy([['2027-06-20', '2027-06-24'], ['2027-07-01', '2027-07-02']], [], []), self::read(self::AIRBNB));
        $this->assertEquals(new Busy([['2027-07-10', '2027-07-12']], [], []), self::read(self::BOOKING));
        // A guide of 2026 shows such a stay of Booking.com in UTC.
        $this->assertSame(['2027-07-01 14:00 10:00'], self::times(self::of("DTSTART:20270701T140000Z\nDTEND:20270705T100000Z")));
        // Nothing booked is a calendar too.
        $this->assertEquals(new Busy([], [], []), self::read("BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR\n"));
    }

    public function test_a_file_of_google_with_a_weekly_event_its_exception_and_its_change(): void
    {
        $busy = self::read(self::GOOGLE);
        // By the clock of Rome, which changes on March 28. Without April 5, and with April 12 moved to the day after.
        $this->assertSame(['2027-03-22 08:00 09:00', '2027-03-29 07:00 08:00', '2027-04-19 07:00 08:00', '2027-04-13 13:00 14:00', '2027-05-02 12:00 13:00'], self::times($busy));
        $this->assertSame([[], []], [$busy->days, $busy->unread]);
    }

    public function test_local_times(): void
    {
        $this->assertSame(['2027-07-01 13:00 14:00'], self::times(self::of("DTSTART;TZID=America/New_York:20270701T090000\nDTEND;TZID=America/New_York:20270701T100000")));
        // Without a zone: that of the place.
        $this->assertSame(['2027-07-01 07:00 08:30'], self::times(self::of("DTSTART:20270701T090000\nDURATION:PT1H30M")));
        // Skipped on March 28: by the clock of before. Twice on October 31: the first one.
        $this->assertSame(['2027-03-28 01:30 02:00'], self::times(self::of("DTSTART;TZID=Europe/Rome:20270328T023000\nDTEND;TZID=Europe/Rome:20270328T040000")));
        $this->assertSame(['2027-10-31 00:30 03:00'], self::times(self::of("DTSTART;TZID=\"Europe/Rome\":20271031T023000\nDTEND;TZID=Europe/Rome:20271031T040000")));
        // A day of the clock and then an hour, over the night on which it changes.
        $this->assertSame([['2027-03-27 11:00', '2027-03-28 11:00']], array_map(fn (array $one): array => array_map(fn (int $at): string => gmdate('Y-m-d H:i', $at), $one), self::of("DTSTART;TZID=Europe/Rome:20270327T120000\nDURATION:P1DT1H")->times));

        if (extension_loaded('intl')) {
            $this->assertSame(['2027-07-01 07:00 08:00'], self::times(self::of("DTSTART;TZID=W. Europe Standard Time:20270701T090000\nDTEND;TZID=W. Europe Standard Time:20270701T100000")));
        }
    }

    public function test_a_file_made_to_fill_the_memory_is_refused(): void
    {
        $minutes = array_map(fn (int $index): string => 'DTSTART:20270301T'.gmdate('His', $index * 60)."Z\nDURATION:PT1M\nRRULE:FREQ=DAILY", range(0, 699));
        $before = memory_get_usage();
        memory_reset_peak_usage();

        foreach (['It has more than 2000 busy times to come.' => fn (): Busy => self::of(...$minutes), 'It has more in it than what is read.' => fn (): Busy => self::read("BEGIN:VCALENDAR\n".str_repeat("BEGIN:VEVENT\nEND:VEVENT\n", 60_000).'END:VCALENDAR')] as $says => $read) {
            try {
                $read();
                $this->fail('It was read.');
            } catch (FetchRefused $refused) {
                $this->assertSame($says, $refused->getMessage());
            }
        }

        // Said many times, what can be there once is wrong and takes no memory. The same for a rule of 2 MB.
        $this->assertSame([[], []], [($busy = self::of("DTSTART:20270701T090000Z\n".rtrim(str_repeat("DTEND:\n", 280_000)), 'DTSTART:20270701T090000Z'."\nDURATION:PT1H\nRRULE:FREQ=DAILY;BYDAY=".rtrim(str_repeat('MO,', 600_000), ',')))->days, $busy->times]);
        $this->assertSame(['broken' => 1, 'repeats' => 1], $busy->unread);
        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function test_midnight_to_midnight_is_whole_days(): void
    {
        $this->assertEquals(new Busy([['2027-06-24', '2027-06-26']], [], []), self::of("DTSTART:20270624T000000\nDTEND:20270626T000000"));
        $this->assertSame([['2027-06-24', '2027-06-26']], self::of("DTSTART:20270623T220000Z\nDTEND:20270625T220000Z")->days);
        // Midnight somewhere else is none here.
        $this->assertSame([], self::of("DTSTART:20270624T000000Z\nDTEND:20270626T000000Z")->days);
    }

    public function test_whole_days(): void
    {
        $this->assertSame([['2027-07-01', '2027-07-02']], self::of('DTSTART;VALUE=DATE:20270701')->days);
        $this->assertSame([['2027-07-01', '2027-07-02']], self::of("DTSTART;VALUE=DATE:20270701\nDTEND;VALUE=DATE:20270701")->days);
        $this->assertSame([['2027-07-01', '2027-07-08']], self::of("DTSTART;VALUE=DATE:20270701\nDURATION:P1W")->days);
        // One that is going on counts, and one that ended does not.
        $this->assertSame([['2027-02-20', '2027-03-02']], self::of("DTSTART;VALUE=DATE:20270220\nDTEND;VALUE=DATE:20270302", "DTSTART;VALUE=DATE:20270220\nDTEND;VALUE=DATE:20270301")->days);
    }

    public function test_the_same_uid(): void
    {
        $old = "UID:a\nSEQUENCE:1\nDTSTART;VALUE=DATE:20270701";
        $this->assertSame([['2027-08-01', '2027-08-02']], self::of($old, "UID:a\nSEQUENCE:2\nDTSTART;VALUE=DATE:20270801")->days);
        $this->assertSame([], self::of($old, "UID:a\nSEQUENCE:2\nSTATUS:CANCELLED\nDTSTART;VALUE=DATE:20270701")->days);
        // Two stays with one UID and nothing that tells which is newer: both are busy.
        $this->assertCount(2, self::of($old, "UID:a\nSEQUENCE:1\nDTSTART;VALUE=DATE:20270801")->days);
        // What this site wrote itself.
        $this->assertSame([], self::of("UID:0123@1.narvi.example.com\nDTSTART;VALUE=DATE:20270701")->days);
        $this->assertCount(1, self::of("UID:0123@2.narvi.example.com\nDTSTART;VALUE=DATE:20270701")->days);
    }

    /**
     * @param  list<string>  $dates
     */
    #[DataProvider('rules')]
    public function test_a_rule_that_is_known(string $start, string $rule, array $dates): void
    {
        $busy = self::of("DTSTART;VALUE=DATE:$start\nRRULE:$rule");
        $this->assertSame([$dates, []], [array_slice(array_column($busy->days, 0), 0, count($dates) + (str_contains($rule, 'COUNT') || str_contains($rule, 'UNTIL') ? 1 : 0)), $busy->unread]);
    }

    /**
     * @return list<array{string, string, list<string>}>
     */
    public static function rules(): array
    {
        return [
            ['20270310', 'FREQ=DAILY;COUNT=3', ['2027-03-10', '2027-03-11', '2027-03-12']],
            ['20270310', 'FREQ=DAILY;INTERVAL=10;UNTIL=20270330', ['2027-03-10', '2027-03-20', '2027-03-30']],
            ['20270310', 'FREQ=WEEKLY;COUNT=2', ['2027-03-10', '2027-03-17']],
            ['20270309', 'FREQ=WEEKLY;BYDAY=TU,TH;COUNT=3', ['2027-03-09', '2027-03-11', '2027-03-16']],
            // The two examples of the RFC in which the first day of the week decides.
            ['20270803', 'FREQ=WEEKLY;INTERVAL=2;COUNT=4;BYDAY=TU,SU;WKST=MO', ['2027-08-03', '2027-08-08', '2027-08-17', '2027-08-22']],
            ['20270803', 'FREQ=WEEKLY;INTERVAL=2;COUNT=4;BYDAY=TU,SU;WKST=SU', ['2027-08-03', '2027-08-15', '2027-08-17', '2027-08-29']],
            // What has no 31st is left out.
            ['20270331', 'FREQ=MONTHLY;COUNT=3', ['2027-03-31', '2027-05-31', '2027-07-31']],
            ['20270401', 'FREQ=MONTHLY;BYMONTHDAY=1,15;COUNT=3', ['2027-04-01', '2027-04-15', '2027-05-01']],
            ['20270309', 'FREQ=MONTHLY;BYDAY=2TU;COUNT=2', ['2027-03-09', '2027-04-13']],
            ['20270326', 'FREQ=MONTHLY;BYDAY=-1FR;COUNT=2', ['2027-03-26', '2027-04-30']],
            ['20280229', 'FREQ=YEARLY', ['2028-02-29']],
            // Long before the window: with a phase, without an end, and with a number that is used up.
            ['20200101', 'FREQ=DAILY;INTERVAL=7', ['2027-03-03', '2027-03-10']],
            ['20200101', 'FREQ=YEARLY;INTERVAL=2', ['2028-01-01', '2030-01-01']],
            ['20200101', 'FREQ=DAILY;COUNT=2618', ['2027-03-01', '2027-03-02']],
            ['20200101', 'FREQ=DAILY;COUNT=100', []],
            // One that is not known, and is over.
            ['20200101', 'FREQ=HOURLY;UNTIL=20200201', []],
        ];
    }

    public function test_an_exception_of_a_whole_day(): void
    {
        $this->assertSame([['2027-03-10', '2027-03-11'], ['2027-03-12', '2027-03-13']], self::of("DTSTART;VALUE=DATE:20270310\nRRULE:FREQ=DAILY;COUNT=3\nEXDATE;VALUE=DATE:20270311")->days);
        // A single time that was cancelled, and then one that was moved.
        $this->assertSame([['2027-03-10', '2027-03-11'], ['2027-03-20', '2027-03-21']], self::of(
            "UID:a\nDTSTART;VALUE=DATE:20270310\nRRULE:FREQ=DAILY;COUNT=3",
            "UID:a\nRECURRENCE-ID;VALUE=DATE:20270311\nDTSTART;VALUE=DATE:20270311\nSTATUS:CANCELLED",
            "UID:a\nRECURRENCE-ID;VALUE=DATE:20270312\nDTSTART;VALUE=DATE:20270320",
        )->days);
    }

    #[DataProvider('unknown')]
    public function test_what_is_not_understood_is_counted_and_never_guessed(string $reason, string $event): void
    {
        $busy = self::of($event, 'DTSTART;VALUE=DATE:20270701');
        $this->assertSame([[['2027-07-01', '2027-07-02']], [], [$reason => 1]], [$busy->days, $busy->times, $busy->unread]);
    }

    /**
     * @return list<array{string, string}>
     */
    public static function unknown(): array
    {
        $day = 'DTSTART;VALUE=DATE:20270310';

        return [
            ...array_map(fn (string $rule): array => ['repeats', "$day\nRRULE:$rule"], [
                'FREQ=HOURLY', 'FREQ=WEEKLY;BYSETPOS=1', 'FREQ=YEARLY;BYMONTH=3', 'FREQ=MONTHLY;BYMONTHDAY=-1', 'FREQ=MONTHLY;BYDAY=2WE;BYMONTHDAY=10', 'FREQ=WEEKLY;BYDAY=1WE', 'FREQ=WEEKLY;COUNT=2;UNTIL=20280101',
                // Its first day is not in it.
                'FREQ=WEEKLY;BYDAY=MO', 'FREQ=DAILY;INTERVAL=0', 'FREQ=DAILY;COUNT=x', 'FREQ=DAILY;FREQ=WEEKLY', 'FREQ=DAILY;WKST=XX', '', 'FREQ=DAILY;X-NEW=1',
            ]),
            ['repeats', "$day\nRDATE;VALUE=DATE:20270315"],
            ['repeats', "$day\nRRULE:FREQ=DAILY;COUNT=2\nEXRULE:FREQ=DAILY"],
            ['zone', "DTSTART;TZID=My zone:20270310T090000\nDTEND;TZID=My zone:20270310T100000"],
            ['broken', 'SUMMARY:No start'],
            ['broken', 'DTSTART;VALUE=DATE:20270230'],
            ['broken', 'DTSTART:20270310T2500'],
            ['broken', "$day\nDTEND;VALUE=DATE:20270301"],
            ['broken', "$day\nDTEND:20270311T100000Z"],
            ['broken', "$day\nDURATION:PT1H"],
            ['broken', "$day\n$day"],
            ['broken', "DTSTART:20270310T100000Z\nDURATION:-PT1H"],
        ];
    }

    public function test_what_ended_long_ago_is_no_news(): void
    {
        $this->assertSame([], self::of("DTSTART;TZID=My zone:20200310T090000\nDTEND;TZID=My zone:20200310T100000")->unread);
    }

    public function test_busy_times_that_are_no_events_are_not_overlooked(): void
    {
        $this->assertSame(['broken' => 1], self::read("BEGIN:VCALENDAR\nBEGIN:VFREEBUSY\nFREEBUSY:20270701T090000Z/PT1H\nEND:VFREEBUSY\nEND:VCALENDAR")->unread);
    }

    public function test_a_changed_series_from_one_time_on_is_not_guessed(): void
    {
        $busy = self::of("UID:a\nDTSTART;VALUE=DATE:20270310\nRRULE:FREQ=DAILY;COUNT=3", "UID:a\nRECURRENCE-ID;VALUE=DATE;RANGE=THISANDFUTURE:20270311\nDTSTART;VALUE=DATE:20270320");
        $this->assertSame([[['2027-03-20', '2027-03-21']], ['repeats' => 1]], [$busy->days, $busy->unread]);
    }

    public function test_a_file_that_would_keep_the_server_busy_is_stopped(): void
    {
        $began = microtime(true);
        $busy = self::of(...array_fill(0, 400, "DTSTART;VALUE=DATE:19700101\nRRULE:FREQ=DAILY;INTERVAL=9999;COUNT=9999"));
        $this->assertGreaterThan(300, $busy->unread['repeats']);
        $this->assertLessThan(10, microtime(true) - $began);
    }

    #[DataProvider('noCalendars')]
    public function test_what_is_no_whole_calendar_is_refused(string $says, string $text): void
    {
        try {
            self::read($text);
            $this->fail('It was read.');
        } catch (FetchRefused $refused) {
            $this->assertStringContainsString($says, $refused->getMessage());
        }
    }

    /**
     * @return list<array{string, string}>
     */
    public static function noCalendars(): array
    {
        return [
            ['is no calendar', ''],
            ['is no calendar', '<!DOCTYPE html><title>Log in</title>'],
            ['is no calendar', "\x1f\x8b\x08BEGIN:VCALENDAR"],
            ['cut off', substr(self::AIRBNB, 0, -20)],
            ['cut off', "BEGIN:VCALENDAR\nBEGIN:VEVENT\nEND:VCALENDAR\nEND:VEVENT"],
            ['cut off', "BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART;VALUE=DATE\nEND:VEVENT\nEND:VCALENDAR"],
            ['cut off', "BEGIN:VCALENDAR\nEND:VCALENDAR\nmore"],
        ];
    }
}
