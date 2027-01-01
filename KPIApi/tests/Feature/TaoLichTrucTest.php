<?php

namespace Tests\Feature;

use App\Models\CaTruc;
use App\Models\ChotThang;
use App\Models\NhanVien;
use App\Models\NhomLich;
use App\Models\NhomTruc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaoLichTrucTest extends TestCase
{
    use RefreshDatabase;

    /** Bác sĩ lãnh đạo theo thứ, từ thứ Hai: người 1 trực nhiều thứ. */
    private const LEADERS = [[1], [2], [1], [3], [1], [2], [1]];

    /** Người 1-3: bác sĩ; 4-9: điều dưỡng; 10: bảo vệ. 2027-01-01 là thứ Sáu. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 09:00:00');
        foreach (range(1, 10) as $i) {
            NhanVien::create(['name' => "Người {$i}", 'job_title' => match (true) {
                $i < 4 => 'Bác sĩ', $i < 7 => 'Điều dưỡng trung cấp', $i < 10 => 'Y sĩ', default => 'Bảo vệ',
            }]);
        }
        $this->signIn($this->account('hr'));
        $this->saveGroups('nurse', [[4, 5], [6, 7], [8, null], [null, null]])->assertOk()->assertJsonPath('message', 'Đã lưu 3 nhóm trực Điều dưỡng.');
    }

    private function saveGroups(string $role, array $groups)
    {
        return $this->putJson('/api/duties/groups', ['role' => $role, 'groups' => $groups]);
    }

    private function create(string $month = '2027-01', array $extra = [])
    {
        return $this->postJson('/api/duties/month', $extra + ['month' => $month, 'mode' => 'auto']);
    }

    private function on(string $date, string $role): array
    {
        return CaTruc::where('date', $date)->where('role', $role)->orderBy('employee_id')->pluck('employee_id')->all();
    }

    public function test_each_role_rotates_on_its_own(): void
    {
        $this->saveGroups('leader', self::LEADERS)->assertOk();
        $this->saveGroups('guard', [[10], [9]])->assertOk();
        $message = $this->create()->assertOk()->json('message');
        $this->assertStringContainsString('Chưa có nhóm nên không xếp: BS chuyên môn.', $message);
        $this->assertSame([[4, 5], [6, 7], [8], [4, 5], [4, 5]], array_map(fn ($d) => $this->on("2027-01-{$d}", 'nurse'), ['01', '02', '03', '04', '31']));
        $this->assertSame([[10], [9], [10]], array_map(fn ($d) => $this->on("2027-01-{$d}", 'guard'), ['01', '02', '31']));
        // Đủ 7 nhóm thì nhóm 1 là thứ Hai: thứ Ba luôn là người 2, thứ Năm luôn là người 3.
        $this->assertSame([[1], [2], [1], [1], [2], [3], [2]], array_map(fn ($d) => $this->on("2027-01-{$d}", 'leader'), ['01', '02', '03', '04', '05', '07', '26']));
    }

    public function test_next_month_continues_every_loop_despite_swaps(): void
    {
        $this->saveGroups('leader', self::LEADERS)->assertOk();
        $this->create()->assertOk();
        CaTruc::where('role', 'leader')->whereIn('date', ['2027-01-30', '2027-01-31'])->update(['employee_id' => 3]); // hai đêm cuối đổi người
        CaTruc::where('date', '2027-01-31')->where('employee_id', 5)->update(['employee_id' => 9]);
        $this->create('2027-02')->assertOk();
        $this->assertSame([[1], [2], [1], [3]], array_map(fn ($d) => $this->on("2027-02-{$d}", 'leader'), ['01', '02', '03', '04'])); // 01/02 là thứ Hai
        $this->assertSame([[6, 7], [8], [4, 5]], array_map(fn ($d) => $this->on("2027-02-{$d}", 'nurse'), ['01', '02', '03']));
    }

    public function test_continue_needs_previous_month(): void
    {
        $this->create('2027-01', ['mode' => 'continue'])->assertJsonValidationErrors('groups');
        $this->assertFalse($this->getJson('/api/duties/plan?month=2027-01')->json('previous'));
        $this->create()->assertOk();
        $this->create('2027-02', ['mode' => 'continue'])->assertOk();
        $this->assertSame([6, 7], $this->on('2027-02-01', 'nurse'));
    }

    public function test_follows_days_already_arranged_in_the_month(): void
    {
        foreach ([6, 7] as $id) {
            CaTruc::create(['employee_id' => $id, 'date' => '2027-01-01', 'role' => 'nurse']);
        }
        $this->create()->assertOk();
        $this->assertSame([[6, 7], [8], [4, 5]], array_map(fn ($d) => $this->on("2027-01-{$d}", 'nurse'), ['01', '02', '03']));
    }

    public function test_manual_start(): void
    {
        $this->saveGroups('guard', [[10]])->assertOk();
        $this->create('2027-01', ['mode' => 'manual', 'starts' => ['nurse' => 2, 'guard' => null]])->assertOk();
        $this->assertSame([[8], [4, 5], []], [$this->on('2027-01-01', 'nurse'), $this->on('2027-01-02', 'nurse'), $this->on('2027-01-01', 'guard')]);
        $this->create('2027-02', ['mode' => 'manual', 'starts' => ['nurse' => 3]])->assertJsonValidationErrors('groups');
        $this->create('2027-02', ['mode' => 'manual', 'starts' => ['nurse' => null]])->assertJsonValidationErrors('groups');
        $this->create('2027-02', ['mode' => 'manual'])->assertJsonValidationErrors('starts');
    }

    public function test_keeps_existing_or_replaces_future(): void
    {
        CaTruc::create(['employee_id' => 9, 'date' => '2027-01-01', 'role' => 'nurse']);
        CaTruc::create(['employee_id' => 9, 'date' => '2027-01-20', 'role' => 'nurse']);
        CaTruc::create(['employee_id' => 1, 'date' => '2027-01-21', 'role' => 'leader']);
        $this->create()->assertOk();
        $this->assertSame([9], $this->on('2027-01-20', 'nurse'));
        $this->travelTo('2027-01-10 09:00:00');
        $this->create('2027-01', ['replace' => true])->assertOk();
        // Ngày đã qua và loại chưa có nhóm thì giữ nguyên.
        $this->assertSame([[9], [6, 7], [1]], [$this->on('2027-01-01', 'nurse'), $this->on('2027-01-20', 'nurse'), $this->on('2027-01-21', 'leader')]);
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view', 'calendar.edit']]));
        $this->create('2027-01', ['replace' => true])->assertForbidden();
        $this->create()->assertOk();
    }

    public function test_reports_people_who_cannot_work(): void
    {
        NhanVien::find(8)->update(['left_on' => '2027-01-05']);
        $this->saveGroups('guard', [[4]])->assertOk();
        $message = $this->create()->assertOk()->json('message');
        $this->assertStringContainsString('01/01 Bảo vệ Người 4', $message); // đã trực điều dưỡng đêm đó
        $this->assertSame([[8], []], [$this->on('2027-01-03', 'nurse'), $this->on('2027-01-06', 'nurse')]);
    }

    public function test_groups(): void
    {
        $this->saveGroups('nurse', [[4, 4]])->assertJsonValidationErrors('groups');
        $this->saveGroups('nurse', [[4], [], [5]])->assertJsonValidationErrors('groups');
        $this->assertSame(['Mỗi người chỉ thuộc một nhóm trực điều dưỡng. Đang ở nhiều nhóm: Người 5.'], $this->saveGroups('nurse', [[4, 5], [5, 6]])->assertUnprocessable()->json('errors.groups'));
        $this->assertStringContainsString('Chưa đúng: Người 2, Người 10.', $this->saveGroups('nurse', [[4, 2], [10]])->assertUnprocessable()->json('errors.groups.0'));
        $this->assertSame([4, 5, 6, 7, 8, 9], collect($this->getJson('/api/calendar')->json('people'))->where('nurse', true)->pluck('id')->sort()->values()->all());
        $this->saveGroups('la', [[4]])->assertJsonValidationErrors('role');
        $this->saveGroups('nurse', [[999]])->assertUnprocessable();
        $this->saveGroups('leader', self::LEADERS)->assertOk();
        $this->assertSame([[[4, 5], [6, 7], [8]], self::LEADERS], [NhomTruc::groups()['nurse'], NhomTruc::groups()['leader']]);
        $this->saveGroups('leader', [])->assertOk();
        CaTruc::create(['employee_id' => 2, 'date' => '2027-01-05', 'role' => 'leader']); // thứ Ba
        $this->assertSame([[], [2], [], [], [], [], []], $this->getJson('/api/duties/plan?month=2027-01')->json('roles.leader.draft'));
        $this->signIn($this->account('employee', null, ['permissions' => ['calendar.view']]));
        $this->saveGroups('nurse', [[4]])->assertForbidden();
    }

    public function test_people_who_left_are_not_accepted(): void
    {
        NhanVien::find(3)->update(['left_on' => '2026-12-28']);
        NhanVien::find(8)->update(['left_on' => '2026-11-30']);
        $this->assertSame(['Nhóm trực không nhận người nghỉ việc. Bỏ ra khỏi nhóm: Người 3.'], $this->saveGroups('leader', [[1], [3]])->assertUnprocessable()->json('errors.groups'));
        $this->saveGroups('nurse', [[4, 5], [8]])->assertJsonValidationErrors('groups');
        // Người đã nghỉ còn trong nhóm vẫn được gửi về kèm ngày nghỉ, để trang chỉ rõ chỗ cần bỏ.
        $people = collect($this->getJson('/api/calendar?month=2027-01')->json('people'))->keyBy('id');
        $this->assertSame(['2026-11-30', null, false], [$people[8]['left'], $people[4]['left'], $people->has(3)]);
        $this->saveGroups('nurse', [[4, 5], [6]])->assertOk();
        $this->assertFalse(collect($this->getJson('/api/calendar?month=2027-01')->json('people'))->contains('id', 8));
    }

    public function test_who_counts_as_nurse(): void
    {
        $of = fn (?string $title, ?string $group = null) => NhomTruc::isNurse((new NhanVien(['job_title' => $title]))->setRelation('workGroup', $group ? new NhomLich(['name' => $group]) : null));
        foreach (['Điều dưỡng', 'điều dưỡng cao đẳng', 'Y sĩ', 'Y sỹ đa khoa'] as $title) {
            $this->assertTrue($of($title), $title);
        }
        foreach (['Bác sĩ', 'Thạc sĩ', 'Dược sĩ', 'Hộ lý', null] as $title) {
            $this->assertFalse($of($title), (string) $title);
        }
        $this->assertTrue($of(null, 'Điều dưỡng'));
    }

    public function test_bad_input(): void
    {
        $this->create('x')->assertJsonValidationErrors('month');
        $this->create('2027-01', ['mode' => 'la'])->assertJsonValidationErrors('mode');
        $this->getJson('/api/duties/plan')->assertJsonValidationErrors('month');
        ChotThang::forceCreate(['month' => '2027-01', 'version' => 1, 'closed_by' => auth()->id(), 'closed_at' => now()]);
        $this->create()->assertJsonValidationErrors('date');
        $this->saveGroups('nurse', [])->assertOk();
        $this->create('2027-02')->assertJsonValidationErrors('groups');
        $this->assertSame(0, CaTruc::count());
    }
}
