<?php

namespace App\Services;

use App\Models\ChotThang;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Xếp kết quả tháng thành bốn sheet Excel. Không có tiền lương. */
final readonly class XuatBangCongService
{
    private const STATUS = ['ok' => '', 'missing' => 'thiếu lượt', 'absent' => 'vắng', 'holiday' => 'nghỉ lễ', 'pending' => 'chưa hết giờ'];

    /** Loại nghỉ không có ký hiệu trong Quy tắc ghi. */
    private const LEAVES = ['off' => 'nghỉ tuần', 'comp_duty' => 'nghỉ bù trực',
        'comp_sunday' => 'nghỉ bù Chủ nhật', 'comp_holiday' => 'nghỉ bù lễ', 'comp_unearned' => 'nghỉ bù không được tính'];

    private const DUTY = ['normal' => 'thường', 'surgery' => 'ngày mổ', 'sunday' => 'Chủ nhật', 'holiday' => 'ngày lễ'];

    private const WEEKDAYS = [1 => 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    public function __construct(private GhiExcelService $writer, private ChotThangService $months) {}

    /** @return string đường dẫn file tạm */
    public function export(Carbon $first, ?ChotThang $closing, Collection $people): string
    {
        return $this->writer->write($this->sheets($first, $closing, $people));
    }

    public static function state(?ChotThang $closing): string
    {
        return $closing
            ? "Đã chốt lần {$closing->version} lúc {$closing->closed_at->format('H:i d/m/Y')}, người chốt: {$closing->closer->name}"
            : 'TẠM TÍNH, xuất lúc '.now()->format('H:i d/m/Y').'. Số liệu còn thay đổi cho đến khi chốt tháng.';
    }

    /** @return list<array> các trang cho GhiExcelService::write() */
    public function sheets(Carbon $first, ?ChotThang $closing, Collection $people): array
    {
        $state = self::state($closing);
        $title = fn (string $name) => ["{$name} THÁNG {$first->format('m/Y')}", $state];
        $known = $people->whereNotNull('result');
        // Loại nghỉ thêm trong Quy tắc ghi: mỗi loại một cột ở cuối.
        $more = array_filter(KyHieuService::items(), fn ($i) => $i['custom']);

        return [
            ['name' => 'Tổng hợp', 'titles' => $title('BẢNG TỔNG HỢP CÔNG'), 'rows' => $known->values()->map(fn ($p, $i) => [...$this->summary($i + 1, $p), ...array_map(fn ($key) => ($p['result']['leaves'][$key] ?? 0) / 2, array_keys($more))])->all(),
                'columns' => ['STT' => 6, 'Mã' => 8, 'Họ và tên' => 28, 'Khoa/phòng' => 24, 'Chức danh' => 18, 'Mức chuẩn (giờ)' => 10, 'Tổng giờ' => 10, 'Vượt mức (giờ)' => 10, 'Thiếu (giờ)' => 10,
                    'Làm thêm ngoài lịch (giờ)' => 12, 'Làm thêm ngày lễ (giờ)' => 12, 'Ngày phép' => 9, 'Ngày chế độ' => 9, 'Ngày không lương' => 9,
                    'Trực thường' => 9, 'Trực ngày mổ' => 9, 'Trực Chủ nhật' => 9, 'Trực ngày lễ' => 9, 'Lỗi nhẹ (lần)' => 9, 'Lỗi nặng (lần)' => 10, 'Điểm trừ gợi ý' => 9] + array_fill_keys(array_map(fn ($i) => "Ngày {$i['name']} ({$i['code']})", $more), 12)],
            ['name' => 'Từng ngày', 'titles' => $title('CHI TIẾT TỪNG NGÀY'), 'rows' => $known->flatMap(fn ($p) => array_map(fn ($date) => $this->day($p, $date), array_keys($p['days'])))->values()->all(),
                'columns' => ['Mã' => 8, 'Họ và tên' => 28, 'Ngày' => 12, 'Thứ' => 6, 'Buổi sáng' => 26, 'Buổi chiều' => 26, 'Lượt chấm' => 26, 'Trễ (phút)' => 8, 'Về sớm (phút)' => 8, 'Ca trực' => 28, 'Làm thêm (phút)' => 10, 'Giờ công' => 9]],
            ['name' => 'Cần lưu ý', 'titles' => $title('CẦN LƯU Ý'), 'rows' => array_map(fn ($w) => [$w['name'], $w['text']], $this->months->warnings($people)),
                'columns' => ['Họ và tên' => 28, 'Nội dung' => 90]],
            ['name' => 'Quy tắc ghi', 'titles' => ['QUY TẮC GHI', 'Thêm /2 là một buổi.'], 'rows' => array_values(array_map(fn ($i) => [$i['code'], $i['name'], $i['note']], KyHieuService::items())),
                'columns' => ['Ký hiệu' => 10, 'Tên' => 28, 'Ghi chú' => 80]],
        ];
    }

    private function summary(int $number, array $p): array
    {
        $r = $p['result'];
        $hours = fn (?int $minutes) => $minutes === null ? null : round($minutes / 60, 2);
        $days = fn (string $type) => ($r['leaves'][$type] ?? 0) / 2; // hai buổi là một ngày

        return [$number, $p['code'], $p['name'], $p['department'], $p['group'], $hours($r['standard']), $hours($r['total']), $hours($r['excess']), $hours($r['shortage_left']),
            $hours($r['outside_left']), $hours($r['holiday_overtime']), $days('P'), $days('CD'), $days('KL'),
            $r['duties']['normal'], $r['duties']['surgery'], $r['duties']['sunday'], $r['duties']['holiday'], $r['light'], $r['heavy'], $r['points']];
    }

    private function day(array $p, string $date): array
    {
        $d = $p['days'][$date];
        $session = function (string $name) use ($d) {
            $s = $d['sessions'][$name] ?? null;
            $label = $s === null ? '' : (match ($s['status']) {
                'leave' => self::LEAVES[$s['leave']] ?? (isset(KyHieuService::items()[$s['leave']]) ? KyHieuService::code($s['leave'], true) : 'nghỉ'),
                'holiday' => KyHieuService::code('holiday', true),
                default => self::STATUS[$s['status']],
            });

            return $s === null ? null : "{$s['from']}–{$s['to']}".($label === '' ? '' : ", {$label}");
        };
        $duty = $d['duty'];
        $day = new DateTimeImmutable($date);

        return [$p['code'], $p['name'], $day, self::WEEKDAYS[(int) $day->format('N')], $session('am'), $session('pm'), implode(' ', $d['punches']),
            array_sum(array_column($d['sessions'], 'late')) ?: null, array_sum(array_column($d['sessions'], 'early')) ?: null,
            $duty ? KyHieuService::code(($duty['role'] ?? '') === 'ward' ? 'ward' : 'duty').' '.self::DUTY[$duty['type']].' '.($duty['in'] ?? '?').'–'.($duty['out'] ?? '?').(self::STATUS[$duty['status']] ? ', '.self::STATUS[$duty['status']] : '').(($d['after_duty'] ?? false) ? '; '.KyHieuService::code('after') : '') : (($d['after_duty'] ?? false) ? KyHieuService::code('after') : null),
            $d['overtime']['minutes'] ?? null, round($d['work_minutes'] / 60, 2)];
    }
}
