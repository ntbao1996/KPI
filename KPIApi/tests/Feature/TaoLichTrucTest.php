<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\NhanVien;
use App\Models\NhomTruc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaoLichTrucTest extends TestCase
{
    use RefreshDatabase;

    /** Người 1-3: bác sĩ; 4-9: điều dưỡng; 10: bảo vệ. 2027-01-01 là thứ Sáu. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 09:00:00');
        foreach (range(1, 10) as $i) {
            NhanVien::create(['name' => "Người {$i}"]);
        }
        $this->signIn($this->account('hr'));
        $this->putJson('/api/duties/groups', ['groups' => [[4, 5], [6, 7], [null, null], [8, null]]])->assertOk()->assertJsonPath('message', 'Đã lưu 3 nhóm trực điều dưỡng.');
    }

    private function create(array $extra = [])
    {
        return $this->postJson('/api/duties/month', $extra + ['month' => '2027-01', 'weekly' => ['leader' => array_fill(1, 7, 1), 'specialist' => [5 => 2, 6 => 3], 'guard' => [1 => 10]], 'start' => 0]);
    }

    private function on(string $date, string $role): array
    {
        return CaTruc::where('date', $date)->where('role', $role)->orderBy('employee_id')->pluck('employee_id')->all();
    }

    public function test_creates_whole_month(): void
    {
        $this->create()->assertOk();
        $this->assertSame(31, CaTruc::where('role', 'leader')->count());
        $this->assertSame([[2], [3], [], [10]], [$this->on('2027-01-08', 'specialist'), $this->on('2027-01-09', 'specialist'), $this->on('2027-01-10', 'specialist'), $this->on('2027-01-11', 'guard')]);
        $this->assertSame([[4, 5], [6, 7], [8], [4, 5], [4, 5]], array_map(fn ($d) => $this->on("2027-01-{$d}", 'nurse'), ['01', '02', '03', '04', '31']));
    }

    public function test_keeps_existing_or_replaces_future(): void
    {
        CaTruc::create(['employee_id' => 9, 'date' => '2027-01-01', 'role' => 'nurse']);
        CaTruc::create(['employee_id' => 9, 'date' => '2027-01-20', 'role' => 'nurse']);
        $this->create()->assertOk();
        $this->assertSame([9], $this->on('2027-01-20', 'nurse'));
        $this->travelTo('2027-01-10 09:00:00');
        $this->create(['replace' => true])->assertOk();
        $this->assertSame([[9], [6, 7]], [$this->on('2027-01-01', 'nurse'), $this->on('2027-01-20', 'nurse')]); // ngày đã qua giữ nguyên
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view', 'calendar.edit']]));
        $this->create(['replace' => true])->assertForbidden();
        $this->create()->assertOk();
    }

    public function test_next_month_continues_the_pattern(): void
    {
        $this->create()->assertOk();
        CaTruc::where('date', '2027-01-22')->where('role', 'specialist')->update(['employee_id' => 9]); // một lần đổi ca
        $plan = $this->getJson('/api/duties/plan?month=2027-02')->assertOk()->json();
        $this->assertSame([2, 3, null, 10, 1], [$plan['weekly']['specialist'][5], $plan['weekly']['specialist'][6], $plan['weekly']['specialist'][7], $plan['weekly']['guard'][1], $plan['weekly']['leader'][3]]);
        $this->assertSame([1, true, [[4, 5], [6, 7], [8]]], [$plan['start'], $plan['previous'], $plan['groups']]); // 31/01 là nhóm 1
        $this->assertSame([null, false], array_values($this->getJson('/api/duties/plan?month=2027-09')->collect()->only(['start', 'previous'])->all()));
    }

    public function test_continue_button(): void
    {
        $follow = fn (string $month) => $this->postJson('/api/duties/month', ['month' => $month, 'continue' => true]);
        $follow('2027-01')->assertJsonValidationErrors('weekly'); // tháng trước chưa có gì
        $this->create()->assertOk();
        CaTruc::where('date', '2027-01-31')->where('employee_id', 5)->update(['employee_id' => 9]); // đêm cuối tháng đổi một người
        $follow('2027-02')->assertOk();
        $this->assertSame([[6, 7], [8], [4, 5], [2], [1]], [$this->on('2027-02-01', 'nurse'), $this->on('2027-02-02', 'nurse'), $this->on('2027-02-03', 'nurse'), $this->on('2027-02-05', 'specialist'), $this->on('2027-02-28', 'leader')]);
        CaTruc::where('role', 'nurse')->where('date', '>=', '2027-02-15')->delete();
        $follow('2027-03')->assertJsonValidationErrors('weekly'); // không biết nối từ nhóm nào
        $this->putJson('/api/duties/groups', ['groups' => []])->assertOk();
        $follow('2027-03')->assertJsonValidationErrors('weekly');
    }

    public function test_groups(): void
    {
        $save = fn (array $groups) => $this->putJson('/api/duties/groups', ['groups' => $groups]);
        $save([[4, 5], [5, 6]])->assertJsonValidationErrors('weekly');
        $save([[999]])->assertUnprocessable();
        $this->assertSame([[4, 5], [6, 7], [8]], NhomTruc::groups());
        $save([[8, 4], [5]])->assertOk();
        $this->assertSame([[8, 4], [5]], NhomTruc::groups());
        NhanVien::find(5)->delete();
        $this->assertSame([[8, 4]], NhomTruc::groups());
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view']]));
        $save([[4]])->assertForbidden();
    }

    public function test_skips_people_who_cannot_work(): void
    {
        NhanVien::find(8)->update(['left_on' => '2027-01-05']);
        $this->assertStringContainsString('Bỏ qua 9 ca', $this->create()->assertOk()->json('message'));
        $this->assertSame([[8], []], [$this->on('2027-01-03', 'nurse'), $this->on('2027-01-06', 'nurse')]);
    }

    public function test_bad_input(): void
    {
        $this->create(['weekly' => ['leader' => [1 => 1], 'specialist' => [1 => 1]]])->assertJsonValidationErrors('weekly');
        $this->create(['start' => 3])->assertJsonValidationErrors('weekly');
        $this->create(['weekly' => [], 'start' => null])->assertJsonValidationErrors('weekly');
        $this->create(['weekly' => ['la' => [1 => 1]]])->assertUnprocessable();
        $this->create(['weekly' => ['leader' => [1 => 999]]])->assertUnprocessable();
        $this->create(['month' => 'x'])->assertJsonValidationErrors('month');
        $this->getJson('/api/duties/plan')->assertJsonValidationErrors('month');
        ChotThang::forceCreate(['month' => '2027-01', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->create()->assertJsonValidationErrors('date');
        $this->assertSame(0, CaTruc::count());
    }
}
