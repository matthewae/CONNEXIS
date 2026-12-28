<?php

namespace Tests\Unit\Workforce;

use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\OvertimeDraw;
use App\Modules\Workforce\OvertimeTicket;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OvertimeDrawTest extends TestCase
{
    /**
     * @param  list<OvertimeTicket>  $tickets
     * @return list<int>
     */
    private function order(array $tickets): array
    {
        return array_map(fn (OvertimeTicket $ticket): int => $ticket->workerId, $tickets);
    }

    public function test_the_same_seed_gives_the_same_order_however_the_workers_are_listed(): void
    {
        $order = $this->order(OvertimeDraw::run(4_839_201_745, [7 => 0, 3 => 2, 12 => 1, 5 => 0]));

        $this->assertSame($order, $this->order(OvertimeDraw::run(4_839_201_745, [3 => 2, 5 => 0, 12 => 1, 7 => 0])));
        $this->assertEqualsCanonicalizing([3, 5, 7, 12], $order);
    }

    /**
     * A stored draw is only a proof as long as nobody changes how the numbers are made.
     */
    public function test_a_stored_draw_stays_repeatable(): void
    {
        $this->assertSame(
            [[5, 780458], [12, 541442], [7, 213876], [3, 216380]],
            array_map(fn (OvertimeTicket $ticket): array => [$ticket->workerId, $ticket->number], OvertimeDraw::run(4_839_201_745, [3 => 2, 5 => 0, 7 => 0, 12 => 1])),
        );
    }

    public function test_the_highest_score_comes_first(): void
    {
        $scores = array_map(fn (OvertimeTicket $ticket): float => $ticket->score(), OvertimeDraw::run(1, array_fill(1, 50, 1)));
        $sorted = $scores;
        rsort($sorted);

        $this->assertSame($sorted, $scores);
    }

    public function test_the_chance_shrinks_with_every_recent_overtime(): void
    {
        $wins = [1 => 0, 2 => 0, 3 => 0];

        foreach (range(1, 6000) as $seed) {
            $wins[OvertimeDraw::run($seed, [1 => 0, 2 => 1, 3 => 3])[0]->workerId]++;
        }

        // Weights of 1, 1/2, and 1/4 make 4/7, 2/7, and 1/7 of all draws.
        $this->assertEqualsWithDelta(4 / 7, $wins[1] / 6000, 0.02);
        $this->assertEqualsWithDelta(2 / 7, $wins[2] / 6000, 0.02);
        $this->assertEqualsWithDelta(1 / 7, $wins[3] / 6000, 0.02);
    }

    #[DataProvider('writtenTimes')]
    public function test_times_are_read_the_way_people_write_them(string $text, ?string $time): void
    {
        $this->assertSame($time, ClockTime::parse($text));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function writtenTimes(): array
    {
        return [
            'with a dot' => ['17.30', '17:30'],
            'with a colon' => [' 17:30 ', '17:30'],
            'without a sign' => ['1730', '17:30'],
            'only the hour' => ['7', '07:00'],
            'an hour that does not exist' => ['24.00', null],
            'a minute that does not exist' => ['17.60', null],
            'words' => ['sore', null],
            'nothing' => ['', null],
        ];
    }

    public function test_durations_read_like_words(): void
    {
        $this->assertSame(['2 jam', '1 jam 30 menit', '45 menit', '0 jam'], array_map(ClockTime::duration(...), [120, 90, 45, 0]));
        $this->assertSame(90, ClockTime::minutesBetween('16:30', '18:00'));
    }
}
