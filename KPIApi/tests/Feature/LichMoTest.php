<?php

namespace Tests\Feature;

use App\Models\ChotThang;
use App\Models\NgayLich;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LichMoTest extends TestCase
{
    use RefreshDatabase;

    /** 2027-02-01 là thứ Hai. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-20 09:00:00');
        NhomTruc::create(['role' => 'nurse', 'group_no' => 1, 'employee_id' => NhanVien::create(['name' => 'Người 1'])->id]);
        $this->signIn($this->account('hr'));
    }

    private function create(array $extra = [])
    {
        return $this->postJson('/api/duties/month', $extra + ['month' => '2027-02', 'mode' => 'auto']);
    }

    /** @return list<int> các ngày trong tháng 02 có mổ */
    private function surgeryDays(): array
    {
        return NgayLich::where('has_surgery', true)->orderBy('date')->pluck('date')->map(fn ($d) => (int) substr($d, 8))->all();
    }

    public function test_default_weekdays_are_marked_when_creating_the_month(): void
    {
        $this->assertSame([1, 3, 4, 6], $this->getJson('/api/calendar?month=2027-02')->json('surgery_weekdays'));
        $this->assertStringContainsString('Đã đánh dấu 16 ngày có mổ, 12 ngày không mổ.', $this->create()->assertOk()->json('message'));
        $this->assertSame([1, 3, 4, 6, 8, 10, 11, 13, 15, 17, 18, 20, 22, 24, 25, 27], $this->surgeryDays());
        $this->assertSame(12, NgayLich::where('has_surgery', false)->where('is_holiday', false)->count());
        $this->assertFalse(NgayLich::where('date', '2027-02-05')->first()->has_surgery); // thứ Sáu
        $this->assertStringNotContainsString('đánh dấu', $this->create()->json('message'));
    }

    public function test_keeps_manual_marks_and_holidays(): void
    {
        NgayLich::create(['date' => '2027-02-01', 'is_holiday' => false, 'has_surgery' => false, 'note' => 'Nghỉ mổ']);
        NgayLich::create(['date' => '2027-02-02', 'is_holiday' => false, 'has_surgery' => true]);
        NgayLich::create(['date' => '2027-02-06', 'is_holiday' => true, 'has_surgery' => null, 'note' => 'Lễ']);
        $this->create(['mode' => 'manual', 'starts' => ['nurse' => 0]])->assertOk();
        $this->assertSame('Nghỉ mổ', NgayLich::where('date', '2027-02-01')->value('note'));
        $this->assertSame([2, 3, 4, 6], array_slice($this->surgeryDays(), 0, 4));
        $day = NgayLich::where('date', '2027-02-06')->first();
        $this->assertSame([true, 'Lễ'], [$day->is_holiday, $day->note]);
    }

    public function test_saved_weekdays(): void
    {
        $this->putJson('/api/surgery-weekdays', ['weekdays' => [5, 2]])->assertOk()->assertJsonPath('message', 'Đã lưu lịch mổ: thứ Ba, thứ Sáu.');
        $this->create()->assertOk();
        $this->assertSame([2, 5, 9, 12, 16, 19, 23, 26], $this->surgeryDays());
        $this->putJson('/api/surgery-weekdays', ['weekdays' => []])->assertOk();
        $this->assertSame([], $this->getJson('/api/calendar')->json('surgery_weekdays'));
        foreach ([['weekdays' => [8]], ['weekdays' => [1, 1]], []] as $bad) {
            $this->putJson('/api/surgery-weekdays', $bad)->assertUnprocessable();
        }
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view']]));
        $this->putJson('/api/surgery-weekdays', ['weekdays' => [1]])->assertForbidden();
    }

    public function test_nothing_is_marked_when_the_month_cannot_be_created(): void
    {
        ChotThang::forceCreate(['month' => '2027-02', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->create()->assertUnprocessable();
        $this->assertSame(0, NgayLich::count());
    }
}
