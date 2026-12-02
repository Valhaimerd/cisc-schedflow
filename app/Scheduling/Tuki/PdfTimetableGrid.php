<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\TransferData;
use DateTimeImmutable;

final class PdfTimetableGrid
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    private function __construct(
        private array $words,
        private array $lines,
        private array $days,
        private array $clocks,
        private array $timeHeading,
        private float $width,
        private float $height,
        private int $rotation,
    ) {}

    public static function detect(array $words, float $width, float $height): ?self
    {
        foreach ([0, 90, 180, 270] as $rotation) {
            $located = array_map(function (array $word) use ($rotation, $width, $height) {
                $word['bounds'] = self::rotate($word['bounds'], $width, $height, $rotation);
                [$left, $top, $right, $bottom] = $word['bounds'];

                return $word + ['x' => ($left + $right) / 2, 'y' => ($top + $bottom) / 2];
            }, $words);
            $lines = self::lines($located);
            foreach ($lines as $line) {
                $days = [];
                $timeHeading = null;
                foreach ($line as $word) {
                    $name = strtolower(trim($word['text'], '.:,'));
                    if (in_array($name, ['time', 'start'], true)) {
                        $timeHeading = $word;
                    }
                    foreach (self::DAYS as $i => $day) {
                        if (in_array($name, [strtolower($day), strtolower(substr($day, 0, 3))], true)) {
                            $days[$i] = $word;
                        }
                    }
                }
                if (count($days) < 2 || ! $timeHeading || $timeHeading['x'] >= reset($days)['x']) {
                    continue;
                }
                $limit = reset($days)['bounds'][0];
                $clocks = [];
                foreach ($lines as $row) {
                    if ($row[0]['y'] <= $timeHeading['y'] + 6) {
                        continue;
                    }
                    $axis = array_values(array_filter($row, fn (array $word) => $word['x'] < $limit));
                    $minutes = self::minutes(self::text($axis));
                    if ($minutes !== null && ($clocks === [] || $minutes > end($clocks)['minutes'])) {
                        $clocks[] = ['minutes' => $minutes, 'y' => $axis[0]['y']];
                    }
                }
                if (count($clocks) >= 2) {
                    return new self($located, $lines, $days, $clocks, $timeHeading, $width, $height, $rotation);
                }
            }
        }

        return null;
    }

    public function rows(int $page, string $pgm): array
    {
        $raster = $this->raster($pgm);
        if ($raster === null) {
            return [];
        }
        $sideways = $this->rotation % 180 === 90;
        $width = $sideways ? $this->height : $this->width;
        $height = $sideways ? $this->width : $this->height;
        $headerY = $this->timeHeading['y'];
        $bottomY = end($this->clocks)['y'];
        $vertical = self::rules($raster, 1, $width - 1, max(0, $headerY - 4), min($height, $bottomY), true);
        $axis = self::column($vertical, $this->timeHeading['x']);
        if ($axis === null) {
            return [];
        }
        [$axisLeft, $axisRight] = $axis;
        $horizontal = self::rules($raster, $headerY, $bottomY, $axisLeft + 2, $axisRight - 2, false);
        $ticks = [];
        $previous = $headerY;
        foreach ($this->clocks as $clock) {
            $possible = array_filter($horizontal, fn (float $y) => $previous < $y && $y < $clock['y']);
            if (count($possible) === 1) {
                $ticks[] = ['y' => reset($possible), 'minutes' => $clock['minutes']];
            }
            $previous = $clock['y'];
        }
        if (count($ticks) < 2) {
            return [];
        }

        $above = array_filter($this->lines, fn (array $line) => $line[0]['y'] < $headerY - 5);
        $header = mb_strimwidth(implode("\n", array_map(self::text(...), $above)), 0, 900);
        $legend = [];
        $legendStart = null;
        foreach ($this->lines as $line) {
            $text = self::text($line);
            if (preg_match('/^(?:Legend\b|\[\d+\])/i', $text)) {
                $legendStart = $line[0]['y'];
            }
            if ($legendStart !== null && $line[0]['y'] - $legendStart < 40) {
                $legend[] = $text;
            }
        }
        $legend = mb_strimwidth(implode("\n", $legend), 0, 600);
        $exam = preg_match('/\b(?:reserved|assessment|exam(?:ination)?)\s+(?:schedule|timetable)\b/i', $header) === 1;
        $rows = [];
        foreach ($this->days as $day => $dayHeading) {
            $column = self::column($vertical, $dayHeading['x']);
            if ($column === null || $column[0] < $axisRight) {
                continue;
            }
            [$left, $right] = $column;
            $edges = [];
            foreach ($ticks as $index => $tick) {
                if (self::hasRule($raster, $tick['y'], $left + 2, $right - 2)) {
                    $edges[] = $index;
                }
            }
            foreach ($edges as $i => $index) {
                $start = $ticks[$index];
                $end = isset($edges[$i + 1]) ? $ticks[$edges[$i + 1]] : null;
                $regionEnd = $end['y'] ?? $bottomY;
                $cell = $this->inside($left, $start['y'], $right, $regionEnd);
                $row = $this->cell($cell, $day, $start['minutes'], $end['minutes'] ?? null, $exam, $header, $legend, $page,
                    [$left, $start['y'], $right, $regionEnd], ($day + 1).'-'.$index);
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    private function cell(array $cell, int $day, int $start, ?int $end, bool $exam, string $header, string $legend, int $page, array $bounds, string $cellId): ?array
    {
        $lines = array_map(self::text(...), self::lines($cell));
        $raw = mb_strimwidth(implode("\n", $lines), 0, 900);
        $first = $lines[0] ?? '';
        if (! preg_match('/^([A-Z]{2,12}\s*\d{1,4}[A-Z]?)\b/', $first, $subject)) {
            return null;
        }
        $sectionPattern = '[A-Z][A-Z0-9-]{1,20}\s+[1-4][A-H]x?\b';
        $labelCount = count(array_filter($lines, fn (string $line) => preg_match('/^[A-Z]{2,12}\s*\d{1,4}[A-Z]?\b/', $line)
            && ! preg_match("/^$sectionPattern/", $line)));
        preg_match("/\b$sectionPattern/", $raw, $section);
        [$venue, $room] = self::venue($raw, $header);
        $startTime = TransferData::displayTime($start / 60);
        $endTime = $end === null ? null : TransferData::displayTime($end / 60);
        $row = ['subject_code' => $subject[1], 'section' => $section[0] ?? '', 'weekday' => (string) ($day + 1),
            'start_time' => $startTime, 'duration_minutes' => $end === null ? '' : (string) ($end - $start), 'room_id' => $room];
        if ($exam) {
            $row['date'] = self::date($raw, $header, $day) ?? '';
        }
        $sideways = $this->rotation % 180 === 90;
        [$x, $y, $right, $bottom] = self::rotate($bounds, $sideways ? $this->height : $this->width,
            $sideways ? $this->width : $this->height, (360 - $this->rotation) % 360);
        $region = ['x' => round($x, 2), 'y' => round($y, 2), 'width' => round($right - $x, 2), 'height' => round($bottom - $y, 2)];
        $evidence = ['kind' => 'pdf', 'page' => $page, 'cell' => $cellId, 'region' => $region,
            'pageSize' => ['width' => $this->width, 'height' => $this->height], 'weekday' => self::DAYS[$day],
            'interval' => ['start' => $startTime, 'end' => $endTime], 'header' => $header, 'venue' => $venue,
            'legend' => $legend, 'raw' => $raw];
        $issue = match (true) {
            $end === null => 'The end boundary is unclear. Use the original sheet or enter this booking manually.',
            $labelCount > 1 => 'Several subject labels share this region. Use the original sheet or enter the bookings manually.',
            default => null,
        };

        return ['dataset' => $exam ? 'assessment_placements' : 'class_placements'] + compact('row', 'evidence', 'issue');
    }

    private function inside(float $left, float $top, float $right, float $bottom): array
    {
        return array_filter($this->words, fn (array $word) => $left < $word['x'] && $word['x'] < $right
            && $top < $word['y'] && $word['y'] < $bottom);
    }

    private static function minutes(string $text): ?int
    {
        if (! preg_match('/^(\d{1,2}):(00|30)(?:\s*([AP]M))?(?=\s|$)/i', $text, $time)) {
            return null;
        }
        $hour = (int) $time[1];
        if (isset($time[3])) {
            if ($hour < 1 || $hour > 12) {
                return null;
            }
            $hour = $hour % 12 + (strtoupper($time[3]) === 'PM' ? 12 : 0);
        }
        $minute = 60 * $hour + (int) $time[2];

        return $minute >= 420 && $minute <= 1140 ? $minute : null;
    }

    private static function date(string $body, string $header, int $day): ?string
    {
        if (preg_match('/\b(20\d\d)-(\d\d)-(\d\d)\b/', $body, $match)) {
            if (checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
                return $match[0];
            }
        }
        if (preg_match('/\bWeek of ([A-Za-z]+ \d{1,2}, 20\d\d)\b/i', $header, $match)) {
            $date = DateTimeImmutable::createFromFormat('!F j, Y', $match[1]);
            if ($date && $date->format('F j, Y') === $match[1] && $date->format('N') === '1') {
                return $date->modify("+$day days")->format('Y-m-d');
            }
        }

        return null;
    }

    private static function venue(string $body, string $header): array
    {
        $label = '/\b(?:CISC\s+)?(?:Room|Laboratory|Lab)\s+[A-Z0-9-]+\b/i';
        $source = preg_match($label, $body) ? $body : $header;
        $lines = array_values(array_filter(explode("\n", $source), fn (string $line) => preg_match($label, $line)));
        $evidence = mb_strimwidth(implode(' · ', $lines), 0, 240);
        preg_match_all($label, $evidence, $options);
        $matches = array_values(array_unique($options[0]));
        $unclear = preg_match('/\b(?:or|TBD|pending)\b|\?/i', $evidence)
            || (count($matches) === 1 && preg_match('/'.preg_quote($matches[0], '/').'\s*[\/&]/i', $evidence));

        return [$evidence, count($matches) === 1 && ! $unclear ? $matches[0] : ''];
    }

    private static function rotate(array $bounds, float $width, float $height, int $rotation): array
    {
        [$x, $y, $right, $bottom] = $bounds;

        return match ($rotation) {
            90 => [$y, $width - $right, $bottom, $width - $x],
            180 => [$width - $right, $height - $bottom, $width - $x, $height - $y],
            270 => [$height - $bottom, $x, $height - $y, $right],
            default => $bounds,
        };
    }

    private function raster(string $pgm): ?callable
    {
        if (! preg_match('/\AP5\s+(\d+)\s+(\d+)\s+255\r?\n/', $pgm, $header)) {
            return null;
        }
        [, $columns, $rows] = $header;
        $columns = (int) $columns;
        $rows = (int) $rows;
        $offset = strlen($header[0]);
        if ($columns < 1 || $rows < 1 || $columns > 1024 || $rows > 1024 || strlen($pgm) !== $offset + $columns * $rows) {
            return null;
        }

        return function (float $x, float $y) use ($pgm, $columns, $rows, $offset): int {
            [$sx, $sy] = match ($this->rotation) {
                90 => [$this->width - $y, $x],
                180 => [$this->width - $x, $this->height - $y],
                270 => [$y, $this->height - $x],
                default => [$x, $y],
            };
            $column = (int) floor($sx * $columns / $this->width);
            $row = (int) floor($sy * $rows / $this->height);

            return $column >= 0 && $column < $columns && $row >= 0 && $row < $rows
                ? ord($pgm[$offset + $row * $columns + $column]) : 255;
        };
    }

    private static function hasRule(callable $pixel, float $at, float $from, float $to): bool
    {
        $above = self::gray($pixel, $at - 2, $from, $to, false);
        $below = self::gray($pixel, $at + 2, $from, $to, false);
        foreach ([-1, -0.5, 0, 0.5, 1] as $offset) {
            if (self::gray($pixel, $at + $offset, $from, $to, false) <= min($above, $below) - 6) {
                return true;
            }
        }

        return false;
    }

    private static function rules(callable $pixel, float $from, float $to, float $start, float $end, bool $vertical): array
    {
        $runs = [];
        $first = $last = null;
        for ($at = $from; $at <= $to; $at += 0.5) {
            if (self::gray($pixel, $at, $start, $end, $vertical) < 233) {
                $first ??= $at;
                $last = $at;
            } elseif ($first !== null) {
                if ($last - $first < 3) {
                    $runs[] = ($first + $last) / 2;
                }
                $first = $last = null;
            }
        }

        return $runs;
    }

    private static function gray(callable $pixel, float $at, float $from, float $to, bool $vertical): int
    {
        if ($to - $from < 6) {
            return 255;
        }
        $levels = [];
        for ($i = 0; $i < 20; $i++) {
            $point = $from + ($to - $from) * $i / 20;
            $levels[] = $vertical ? $pixel($at, $point) : $pixel($point, $at);
        }
        sort($levels, SORT_NUMERIC);

        // A rule spans at least 80% of the cross-section. Font strokes and borders elsewhere do not count.
        return $levels[15];
    }

    private static function column(array $rules, float $x): ?array
    {
        foreach ($rules as $i => $left) {
            if ($left < $x && ($rules[$i + 1] ?? 0) > $x) {
                return [$left, $rules[$i + 1]];
            }
        }

        return null;
    }

    private static function lines(array $words): array
    {
        usort($words, fn (array $a, array $b) => $a['y'] <=> $b['y']);
        $lines = [];
        $previous = -9;
        foreach ($words as $word) {
            if ($word['y'] - $previous > 3) {
                $lines[] = [];
                $previous = $word['y'];
            }
            $lines[array_key_last($lines)][] = $word;
        }
        foreach ($lines as &$line) {
            usort($line, fn (array $a, array $b) => $a['x'] <=> $b['x']);
        }
        unset($line);

        return $lines;
    }

    private static function text(array $words): string
    {
        return implode(' ', array_column($words, 'text'));
    }
}
