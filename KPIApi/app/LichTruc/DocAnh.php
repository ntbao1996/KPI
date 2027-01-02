<?php

namespace App\LichTruc;

use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Đọc ảnh chụp bảng lịch trực (ngày nằm ngang, mỗi loại trực một hàng) ngay trên máy chủ, không gửi ảnh ra ngoài.
 * Dò khung bảng bằng các đường kẻ đen, rồi đọc chữ từng ô bằng bộ đọc chữ có sẵn của Windows. Bộ đọc này không có dấu tiếng Việt.
 */
final class DocAnh
{
    /** Ảnh được phóng về bề ngang này để chữ đủ lớn. */
    private const WIDTH = 2900;

    private const STRIPS = 50;

    private const STRIP_HEIGHT = 90;

    /** Mỗi dòng chữ được đọc lại theo các cỡ này; âm là lấy từ ảnh gốc, dương là ảnh đã làm sạch. */
    private const ZOOMS = [1.6, -1.6, -1.1, -2.1];

    /** @var list<string> mỗi dòng điểm ảnh là một chuỗi 0, 1; đã bỏ đường kẻ */
    private array $ink = [];

    private int $width;

    private int $height;

    /** @return array{month: int, cells: array<int, array<string, list<list<string>>>>} ngày => loại trực => từng tên, mỗi tên gồm các cách đọc */
    public function read(string $content): array
    {
        $size = @getimagesizefromstring($content);
        $size !== false || throw new RuntimeException('Không mở được ảnh. Dùng ảnh PNG hoặc JPG.');
        $size[0] * $size[1] <= 40_000_000 || throw new RuntimeException('Ảnh quá lớn. Cắt ảnh còn phần bảng lịch trực rồi thử lại.');
        $size[0] >= 500 && $size[1] >= 100 || throw new RuntimeException('Ảnh quá nhỏ, không đọc được chữ.');
        $image = @imagecreatefromstring($content) ?: throw new RuntimeException('Không mở được ảnh. Dùng ảnh PNG hoặc JPG.');
        $image = imagescale($image, (int) ($size[0] * min(3, self::WIDTH / $size[0], 4000 / $size[1])), -1, IMG_BICUBIC);
        [$this->width, $this->height] = [imagesx($image), imagesy($image)];

        [$bands, $columns] = $this->frame($image);
        $words = $this->recognize(['sach' => $this->picture(0, 0, $this->width, $this->height), 'goc' => $image]);
        $blocks = $this->blocks($bands, $columns, array_merge(...array_values($words)));
        $found = $this->lines($blocks['cells'], $words);

        return ['month' => $blocks['month'], 'cells' => $this->readStrips($found, $image)];
    }

    /**
     * Tách đường kẻ khỏi chữ. Chỉ dùng kênh đỏ nên ô tô đỏ, tô vàng thành nền trắng.
     *
     * @return array{list<array{int, int}>, callable(int, int): list<int>} các hàng của bảng; hàm lấy các đường dọc trong một hàng
     */
    private function frame(GdImage $image): array
    {
        $rows = [];
        for ($y = 0; $y < $this->height; $y++) {
            $row = '';
            for ($x = 0; $x < $this->width; $x++) {
                $row .= ((imagecolorat($image, $x, $y) >> 16) & 255) < 150 ? '1' : '0';
            }
            $rows[] = $row;
        }
        // Nét dài hơn hẳn nét chữ là đường kẻ.
        $pattern = '/1{'.intdiv($this->width, 50).',}/';
        $this->ink = $rows;
        $across = $down = [];
        foreach ($rows as $y => $row) {
            preg_match_all($pattern, $row, $runs, PREG_OFFSET_CAPTURE);
            $across[$y] = array_sum(array_map(fn ($run) => strlen($run[0]), $runs[0]));
            foreach ($runs[0] as [$run, $x]) {
                $this->ink[$y] = substr_replace($this->ink[$y], str_repeat('0', strlen($run)), $x, strlen($run));
            }
        }
        for ($x = 0; $x < $this->width; $x++) {
            $column = '';
            foreach ($rows as $row) {
                $column .= $row[$x];
            }
            preg_match_all($pattern, $column, $runs, PREG_OFFSET_CAPTURE);
            foreach ($runs[0] as [$run, $y]) {
                $down[$x][] = [$y, $y + strlen($run)];
                for ($end = $y + strlen($run); $y < $end; $y++) {
                    $this->ink[$y][$x] = '0';
                }
            }
        }
        $least = max($across) * 0.6;
        $least >= $this->width * 0.25 || throw new RuntimeException('Không thấy khung bảng trong ảnh. Dùng ảnh chụp màn hình hoặc ảnh quét thẳng, rõ đường kẻ, hoặc nạp bằng file Excel.');
        $borders = $this->centers(array_keys(array_filter($across, fn ($length) => $length >= $least)));
        $bands = [];
        for ($i = 1; $i < count($borders); $i++) {
            $borders[$i] - $borders[$i - 1] > 12 && $bands[] = [$borders[$i - 1], $borders[$i]];
        }

        return [$bands, fn (int $top, int $bottom) => $this->centers(array_keys(array_filter($down, function ($runs) use ($top, $bottom) {
            foreach ($runs as [$from, $to]) {
                if (min($to, $bottom) - max($from, $top) >= 0.8 * ($bottom - $top)) {
                    return true;
                }
            }

            return false;
        })))];
    }

    /** Gộp các số liền nhau thành một, lấy số ở giữa. */
    private function centers(array $numbers): array
    {
        $groups = [];
        foreach ($numbers as $n) {
            if ($groups && $n - end($groups)[1] <= 4) {
                $groups[count($groups) - 1][1] = $n;
            } else {
                $groups[] = [$n, $n];
            }
        }

        return array_map(fn ($g) => intdiv($g[0] + $g[1], 2), $groups);
    }

    /**
     * Xác định ô nào là ngày nào, loại trực nào.
     *
     * @return array{month: int, cells: list<array{day: int, role: string, box: array{int, int, int, int}}>}
     */
    private function blocks(array $bands, callable $columns, array $words): array
    {
        $in = fn (int $x0, int $y0, int $x1, int $y1) => array_filter($words, fn ($w) => $w['cx'] > $x0 && $w['cx'] < $x1 && $w['cy'] > $y0 && $w['cy'] < $y1);
        $cells = $months = [];
        $days = $role = null; // $days: [x trái, x phải, ngày] của khối đang đọc
        foreach ($bands as [$top, $bottom]) {
            $dates = [];
            foreach ($in(0, $top, $this->width, $bottom) as $w) {
                if (preg_match('~(?<!\d)(\d{1,2})/(\d{1,2})(?!\d)~', $w['text'], $m) && $m[1] >= 1 && $m[1] <= 31 && $m[2] >= 1 && $m[2] <= 12) {
                    $dates[] = ['x' => $w['cx'], 'day' => (int) $m[1]];
                    $months[] = (int) $m[2];
                }
            }
            if (count($dates) >= 3) {
                $edges = $columns($top, $bottom);
                // Ngày tăng đều theo ô, nên các ô đọc được sẽ chỉ ra ngày của ô đọc không được.
                $votes = [];
                for ($i = 1; $i < count($edges); $i++) {
                    foreach ($dates as $d) {
                        $d['x'] > $edges[$i - 1] && $d['x'] < $edges[$i] && $votes[] = $d['day'] - $i;
                    }
                }
                $votes || throw new RuntimeException('Không thấy đường kẻ giữa các ngày. Dùng ảnh rõ hơn hoặc nạp bằng file Excel.');
                $shift = self::most($votes);
                $first = min(array_column($dates, 'x'));
                $days = [];
                for ($i = 1; $i < count($edges); $i++) {
                    $day = $i + $shift;
                    // Ô tên loại trực đứng trước ngày đầu tiên của khối; khối bắt đầu từ ngày 1 hoặc ngay sau khối trước.
                    $label = implode(' ', array_column($in($edges[$i - 1], $top, $edges[$i], $bottom), 'text'));
                    if ($day >= 1 && $day <= 31 && ($edges[$i] > $first || ! preg_match('/NG.?.?Y/', self::fold($label)) && $i > 1)) {
                        $days[] = [$edges[$i - 1], $edges[$i], $day];
                    }
                }
                $role = null;

                continue;
            }
            if (! $days) {
                continue;
            }
            $role = self::role(implode(' ', array_column($in(0, $top, $days[0][0], $bottom), 'text'))) ?? $role;
            if ($role !== null) {
                foreach ($days as [$left, $right, $day]) {
                    $cells[] = ['day' => $day, 'role' => $role, 'box' => [$left + 4, $top + 3, $right - 4, $bottom - 3]];
                }
            }
        }
        $cells || throw new RuntimeException('Không nhận ra bảng lịch trực trong ảnh. Ảnh phải có hàng ngày dạng 01/01 và tên loại trực ở cột đầu.');

        return ['month' => self::most($months), 'cells' => $cells];
    }

    /** Loại trực theo chữ ở cột đầu, kể cả khi đọc sai dấu. */
    public static function role(string $label): ?string
    {
        $label = self::fold($label);

        return match (true) {
            (bool) preg_match('/L.?NH ?D|DAO|DA0/', $label) => 'leader',
            (bool) preg_match('/CHU.{1,2}N|MON\b/', $label) => 'specialist',
            (bool) preg_match('/D ?D ?U.?.?NG|DIEU|DDU/', $label) => 'nurse',
            (bool) preg_match('/BA.? V|\bVE\b/', $label) => 'guard',
            (bool) preg_match('/TR.C KHOA/', $label) => 'ward',
            default => null,
        };
    }

    private static function fold(string $text): string
    {
        return Str::upper(Str::ascii(Str::squish($text)));
    }

    private static function most(array $values): int
    {
        $count = array_count_values($values);
        arsort($count);

        return array_key_first($count);
    }

    /** Tìm từng dòng chữ trong mỗi ô theo nét mực, kèm chữ đã đọc được ở lần đọc cả trang. */
    private function lines(array $cells, array $words): array
    {
        $found = [];
        foreach ($cells as $cell) {
            [$x0, $y0, $x1, $y1] = $cell['box'];
            $segments = [];
            for ($y = $y0; $y < $y1; $y++) {
                if (substr_count($this->ink[$y], '1', $x0, $x1 - $x0) < 2) {
                    continue;
                }
                if ($segments && $y - end($segments)[1] <= 3) {
                    $segments[count($segments) - 1][1] = $y;
                } else {
                    $segments[] = [$y, $y];
                }
            }
            $tallest = $segments ? max(array_map(fn ($s) => $s[1] - $s[0], $segments)) : 0;
            $segments = array_filter($segments, fn ($s) => max(9, $tallest * 0.5) <= $s[1] - $s[0]); // bỏ dấu lẻ, vết bẩn
            foreach ($segments as [$top, $bottom]) {
                [$left, $right] = [$x1, $x0];
                for ($y = $top; $y <= $bottom; $y++) {
                    $row = substr($this->ink[$y], $x0, $x1 - $x0);
                    if (($at = strpos($row, '1')) !== false) {
                        $left = min($left, $x0 + $at);
                        $right = max($right, $x0 + strrpos($row, '1'));
                    }
                }
                if ($right - $left < 12) {
                    continue;
                }
                $texts = [];
                foreach ($words as $page) {
                    $line = array_filter($page, fn ($w) => $w['cx'] > $x0 && $w['cx'] < $x1 && $w['cy'] > $top - 4 && $w['cy'] < $bottom + 4);
                    usort($line, fn ($a, $b) => $a['cx'] <=> $b['cx']);
                    $texts[] = implode(' ', array_column($line, 'text'));
                }
                $found[] = ['day' => $cell['day'], 'role' => $cell['role'], 'box' => [$left, $top, $right + 1, $bottom + 1], 'texts' => $texts];
            }
        }

        return $found;
    }

    /** Đọc lại từng dòng chữ khi để riêng và lặp vài lần: tên ngắn đọc cả trang hay bị bỏ sót. */
    private function readStrips(array $found, GdImage $image): array
    {
        $sheets = [];
        foreach (array_chunk($found, self::STRIPS) as $n => $chunk) {
            $sheet = imagecreatetruecolor(1900, count($chunk) * self::STRIP_HEIGHT + 20);
            imagefill($sheet, 0, 0, 0xFFFFFF);
            foreach ($chunk as $i => $line) {
                [$x0, $y0, $x1, $y1] = $line['box'];
                [$w, $h] = [$x1 - $x0, $y1 - $y0];
                $part = $this->picture($x0, $y0, $w, $h);
                foreach (self::ZOOMS as $copy => $zoom) {
                    $fit = min(abs($zoom), 70 / $h, 420 / $w);
                    [$from, $x, $y] = $zoom > 0 ? [$part, 0, 0] : [$image, $x0, $y0];
                    imagecopyresampled($sheet, $from, 20 + $copy * 460, $i * self::STRIP_HEIGHT + 10, $x, $y, (int) ($w * $fit), (int) ($h * $fit), $w, $h);
                }
            }
            $sheets["o{$n}"] = $sheet;
        }
        $cells = [];
        $read = $sheets ? $this->recognize($sheets) : [];
        foreach ($found as $i => $line) {
            $texts = $line['texts'];
            $row = array_filter($read['o'.intdiv($i, self::STRIPS)], fn ($w) => intdiv((int) $w['cy'], self::STRIP_HEIGHT) === $i % self::STRIPS);
            foreach (array_keys(self::ZOOMS) as $copy) {
                $part = array_filter($row, fn ($w) => intdiv((int) $w['cx'], 460) === $copy);
                usort($part, fn ($a, $b) => $a['cx'] <=> $b['cx']);
                $texts[] = implode(' ', array_column($part, 'text'));
            }
            $cells[$line['day']][$line['role']][] = array_values(array_unique(array_filter($texts, fn ($t) => $t !== '')));
        }
        ksort($cells);

        return $cells;
    }

    /** Một phần ảnh đã làm sạch. */
    private function picture(int $x0, int $y0, int $w, int $h): GdImage
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, 0xFFFFFF);
        for ($y = 0; $y < $h; $y++) {
            $row = substr($this->ink[$y0 + $y], $x0, $w);
            for ($x = strpos($row, '1'); $x !== false; $x = strpos($row, '1', $x + 1)) {
                imagesetpixel($image, $x, $y, 0);
            }
        }

        return $image;
    }

    /**
     * @param  array<string, GdImage>  $images
     * @return array<string, list<array{text: string, cx: float, cy: float}>>
     */
    private function recognize(array $images): array
    {
        PHP_OS_FAMILY === 'Windows' || throw new RuntimeException('Đọc ảnh chỉ chạy được khi máy chủ là Windows. Dùng file Excel thay cho ảnh.');
        $folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lich_truc_'.Str::random(20);
        File::makeDirectory($folder);
        try {
            foreach ($images as $name => $image) {
                imagepng($image, "{$folder}/{$name}.png", 1);
            }
            set_time_limit(120);
            // Web server có thể lược bớt biến môi trường mà PowerShell và .NET cần.
            $windows = getenv('SystemRoot') ?: 'C:\\Windows';
            $env = ['SystemRoot' => $windows, 'windir' => $windows, 'SystemDrive' => substr($windows, 0, 2), 'PSModulePath' => "{$windows}\\System32\\WindowsPowerShell\\v1.0\\Modules"];
            $run = Process::timeout(60)->env($env)->run(["{$windows}\\System32\\WindowsPowerShell\\v1.0\\powershell.exe", '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', __DIR__.DIRECTORY_SEPARATOR.'doc_chu.ps1', '-Folder', $folder]);
            $run->exitCode() !== 3 || throw new RuntimeException('Máy chủ chưa có bộ đọc chữ của Windows. Cài một gói ngôn ngữ có phần nhận dạng chữ (OCR), hoặc dùng file Excel.');
            if ($run->failed() || ! is_file("{$folder}/chu.txt")) {
                report(new RuntimeException('Đọc chữ trong ảnh bị lỗi: '.$run->errorOutput()));
                throw new RuntimeException('Bộ đọc chữ trong ảnh bị lỗi. Thử lại hoặc dùng file Excel.');
            }
            $words = array_fill_keys(array_keys($images), []);
            foreach (file("{$folder}/chu.txt", FILE_IGNORE_NEW_LINES) as $line) {
                [$file, $x, $y, $w, $h, $text] = explode("\t", $line, 6) + array_fill(0, 6, '');
                $words[basename($file, '.png')][] = ['text' => $text, 'cx' => $x + $w / 2, 'cy' => $y + $h / 2];
            }

            return $words;
        } finally {
            File::deleteDirectory($folder);
        }
    }
}
