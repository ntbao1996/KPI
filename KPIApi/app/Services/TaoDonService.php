<?php

namespace App\Services;

use App\Models\DonTu;
use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kiểm tra và tạo đơn. */
final readonly class TaoDonService
{
    public function __construct(private NghiBuService $comp, private DuyetDonService $flow) {}

    /**
     * @param  array  $data  đã kiểm tra định dạng: kind, date, session (am, pm, all), leave_type, from, to, source_type, source_date, fault, reason
     * @return list<DonTu> nghỉ cả ngày tạo một đơn cho mỗi buổi
     */
    public function create(User $user, NhanVien $employee, array $data): array
    {
        return DB::transaction(function () use ($user, $employee, $data) {
            // Khóa theo người để hai đơn gửi cùng lúc không trùng nhau.
            $employee = NhanVien::lockForUpdate()->findOrFail($employee->id);
            $base = ['employee_id' => $employee->id, 'kind' => $data['kind'], 'date' => $data['date'], 'reason' => $data['reason'], 'created_by' => $user->id];
            $rows = match ($data['kind']) {
                'leave' => $this->leave($employee, $data),
                'comp' => $this->compensation($employee, $data),
                'overtime' => $this->overtime($employee, $data),
                'holiday' => $this->holiday($employee, $data),
                'punch' => $this->punch($employee, $data),
                'exempt' => $this->exempt($employee, $data),
            };

            return array_map(function ($row) use ($base, $employee) {
                $entry = (new DonTu($base + $row))->setRelation('employee', $employee);
                $entry->status = $this->flow->firstStatus($entry);
                $entry->save();

                return $entry;
            }, $rows);
        });
    }

    private function leave(NhanVien $employee, array $data): array
    {
        $rows = [];
        foreach ($this->restSessions($employee, $data) as $session => $start) {
            $late = now() >= $start;
            if ($late && $data['leave_type'] === 'off') {
                $this->fail('date', 'Nghỉ tuần phải đăng ký trước khi buổi nghỉ bắt đầu.');
            }
            $rows[] = ['session' => $session, 'leave_type' => $data['leave_type'], 'is_late' => $late];
        }

        return $rows;
    }

    private function compensation(NhanVien $employee, array $data): array
    {
        $sessions = $this->restSessions($employee, $data);
        if (now() >= min($sessions)) {
            $this->fail('date', 'Nghỉ bù phải đăng ký trước khi buổi nghỉ bắt đầu.');
        }
        [$type, $from] = [$data['source_type'], $data['source_date']];
        $source = collect($this->comp->sources($employee, Carbon::parse($data['date'])->startOfMonth()))->first(fn ($s) => $s['type'] === $type && $s['date'] === $from);
        if (! $source) {
            $this->fail('source_date', 'Không có buổi nghỉ bù này trong tháng của ngày nghỉ. Hết tháng thì mất; ra trực Chủ nhật thì không có.');
        }
        if (count($sessions) > $source['earned'] - $source['used']) {
            $this->fail('source_date', 'Nguồn này không còn đủ buổi nghỉ bù.');
        }
        if ($data['date'] === $from || ($type === 'duty' && $data['date'] < $from)) {
            $this->fail('date', $type === 'duty' ? 'Nghỉ bù ca trực phải từ ngày ra trực trở đi.' : 'Không nghỉ bù vào chính ngày được bù.');
        }
        if ($type === 'holiday' && $this->active($employee)->where('kind', 'holiday')->where('date', $from)->exists()) {
            $this->fail('source_date', 'Ngày lễ này đã chọn ghi làm thêm, không nghỉ bù được nữa.');
        }

        return array_map(fn ($session) => ['session' => $session, 'source_type' => $type, 'source_date' => $from], array_keys($sessions));
    }

    private function overtime(NhanVien $employee, array $data): array
    {
        $start = LichLamViec::minutes($data['from']);
        $end = LichLamViec::minutes($data['to']) ?: 1440; // đến 00:00 là hết ngày
        if ($start >= $end) {
            $this->fail('to', 'Giờ kết thúc phải sau giờ bắt đầu. Làm qua nửa đêm thì khai thành hai đơn.');
        }
        if ($this->active($employee)->where('kind', 'overtime')->where('date', $data['date'])->where('starts_min', '<', $end)->where('ends_min', '>', $start)->exists()) {
            $this->fail('from', 'Đã có đơn làm thêm trùng khoảng giờ này.');
        }

        return [['starts_min' => $start, 'ends_min' => $end]];
    }

    private function holiday(NhanVien $employee, array $data): array
    {
        if (! NgayLich::where('date', $data['date'])->where('is_holiday', true)->exists()) {
            $this->fail('date', 'Ngày này chưa được đánh dấu là ngày lễ.');
        }
        if ($this->active($employee)->where('kind', 'holiday')->where('date', $data['date'])->exists()) {
            $this->fail('date', 'Đã có đơn ghi làm thêm cho ngày lễ này.');
        }
        if ($this->active($employee)->where('kind', 'comp')->where('source_type', 'holiday')->where('source_date', $data['date'])->exists()) {
            $this->fail('date', 'Ngày lễ này đã đăng ký nghỉ bù, không ghi làm thêm được nữa.');
        }

        return [[]];
    }

    private function punch(NhanVien $employee, array $data): array
    {
        $minute = LichLamViec::minutes($data['from']);
        if (Carbon::parse("{$data['date']} {$data['from']}") > now()) {
            $this->fail('from', 'Không bổ sung giờ chưa tới.');
        }
        if ($this->active($employee)->where('kind', 'punch')->where('date', $data['date'])->where('starts_min', $minute)->exists()) {
            $this->fail('from', 'Đã có đơn bổ sung giờ này.');
        }

        return [['starts_min' => $minute]];
    }

    private function exempt(NhanVien $employee, array $data): array
    {
        $rows = [];
        foreach ($this->pick($employee, $data) as $session => $start) {
            if ($this->active($employee)->where('kind', 'exempt')->where('date', $data['date'])->where('session', $session)->where('fault', $data['fault'])->exists()) {
                $this->fail('session', 'Đã có đơn miễn cho buổi này.');
            }
            $rows[] = ['session' => $session, 'fault' => $data['fault']];
        }

        return $rows;
    }

    /** Buổi muốn nghỉ, chưa có đơn nghỉ nào khác. */
    private function restSessions(NhanVien $employee, array $data): array
    {
        $sessions = $this->pick($employee, $data);
        if ($this->active($employee)->whereIn('kind', ['leave', 'comp'])->where('date', $data['date'])->whereIn('session', array_keys($sessions))->exists()) {
            $this->fail('session', 'Buổi này đã có đơn nghỉ khác.');
        }

        return $sessions;
    }

    /** @return non-empty-array<string, Carbon> buổi có trong lịch => giờ bắt đầu */
    private function pick(NhanVien $employee, array $data): array
    {
        $day = Carbon::parse($data['date']);
        $period = DotLich::whereDate('starts_on', '<=', $data['date'])->orderByDesc('starts_on')->first();
        $slots = $period ? LichLamViec::where('schedule_period_id', $period->id)->where('employee_id', $employee->id)->where('weekday', $day->dayOfWeekIso)
            ->when($data['session'] !== 'all', fn ($q) => $q->where('session', $data['session']))->orderBy('session')->get()->groupBy('session') : collect();
        if ($slots->isEmpty()) {
            $this->fail('session', $period ? 'Không có lịch làm buổi này nên không cần đơn.' : 'Ngày này chưa có đợt lịch nào áp dụng.');
        }

        // Thứ Sáu có hai lịch thì lấy giờ sớm hơn.
        return $slots->map(fn ($s) => $day->copy()->addMinutes($s->min('starts_min')))->all();
    }

    private function active(NhanVien $employee)
    {
        return DonTu::active()->where('employee_id', $employee->id);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
