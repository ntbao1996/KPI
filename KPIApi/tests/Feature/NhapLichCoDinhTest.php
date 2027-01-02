<?php

namespace Tests\Feature;

use App\Models\DotLich;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Services\GhiExcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class NhapLichCoDinhTest extends TestCase
{
    use RefreshDatabase;

    private DotLich $period;

    private NhanVien $an;

    private NhanVien $binh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = DotLich::create(['name' => 'Đợt 1', 'starts_on' => '2026-11-16']);
        $this->an = NhanVien::create(['name' => 'Trần Văn An', 'code' => '11']);
        $this->binh = NhanVien::create(['name' => 'Lê Thị Bình', 'code' => '12']);
        foreach ([$this->an, $this->binh] as $e) {
            foreach (['am' => [420, 660], 'pm' => [780, 1020]] as $session => [$from, $to]) {
                LichLamViec::insert(['schedule_period_id' => $this->period->id, 'employee_id' => $e->id, 'weekday' => 1, 'session' => $session, 'kind' => 'normal', 'starts_min' => $from, 'ends_min' => $to]);
            }
        }
        $this->signIn($this->account('admin'));
    }

    /** @param list<string> $columns */
    private function preview(array $columns, array $rows, array $titles = [])
    {
        $path = app(GhiExcelService::class)->write([['name' => 'A', 'titles' => $titles, 'columns' => array_fill_keys($columns, 12), 'rows' => $rows]]);
        $content = file_get_contents($path);
        unlink($path);

        return $this->upload($content);
    }

    private function upload(string $content)
    {
        return $this->post('/api/schedules/import/preview', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', $content)], ['Accept' => 'application/json']);
    }

    private function save(array $rows)
    {
        return $this->postJson("/api/schedules/{$this->period->id}/import", ['rows' => $rows]);
    }

    private function slots(NhanVien $e): array
    {
        return LichLamViec::where('employee_id', $e->id)->orderBy('weekday')->orderBy('session')->get()->mapWithKeys(fn ($s) => [$s->slot() => $s->label()])->all();
    }

    public function test_template_can_be_read_back_unchanged(): void
    {
        $content = $this->get("/api/schedules/{$this->period->id}/template")->assertOk()->streamedContent();
        $data = $this->upload($content)->assertOk()->assertJsonCount(2, 'rows')->assertJsonCount(16, 'columns')->json();
        $this->assertSame([$this->an->id, $this->binh->id], array_column($data['rows'], 'employee_id'));
        $this->assertSame($this->slots($this->an), array_filter($data['rows'][0]['slots']));
    }

    public function test_any_layout_with_the_right_column_names(): void
    {
        $row = $this->preview(['STT', 'CN chiều', 'Ghi chú', 'thứ 2 SANG', 'Họ tên', 'Thứ Sáu không mổ sáng', 'Thứ Tư', 'T3 sáng vào', 'T3 sáng ra'],
            [[1, '13h-17h', 'x', '7h30 - 11h30', 'TRAN VAN AN', '', '07:00-11:00, 13:00–17:00', 0.3125, '11:30']], ['LỊCH LÀM VIỆC', 'Từ tháng 11'])->assertOk()->json('rows.0');
        $this->assertSame([$this->an->id, null, [], 5], [$row['employee_id'], $row['note'], $row['errors'], $row['line']]);
        $this->assertEquals(['7-normal-pm' => '13:00–17:00', '1-normal-am' => '07:30–11:30', '5-no_surgery-am' => '', '3-normal-am' => '07:00–11:00', '3-normal-pm' => '13:00–17:00', '2-normal-am' => '07:30–11:30'], $row['slots']);
    }

    public function test_two_row_header(): void
    {
        $cell = fn ($at, $text) => "<c r=\"{$at}\" t=\"inlineStr\"><is><t>{$text}</t></is></c>";
        $xml = '<sheetData><row r="2">'.$cell('A2', 'Mã chấm công').$cell('B2', 'Họ và tên').$cell('C2', 'Thứ 2').$cell('E2', 'Thứ 3').'</row>'
            .'<row r="3">'.$cell('C3', 'Sáng').$cell('D3', 'Chiều').$cell('E3', 'Sáng').$cell('F3', 'Chiều').'</row>'
            .'<row r="4">'.$cell('A4', '011').$cell('C4', '08:00-11:00').$cell('F4', '13:00-16:00').'</row></sheetData>';
        $path = app(GhiExcelService::class)->write([['name' => 'A', 'xml' => $xml]]);
        $row = $this->upload(file_get_contents($path))->assertOk()->assertJsonCount(1, 'rows')->json('rows.0');
        unlink($path);
        $this->assertSame($this->an->id, $row['employee_id']);
        $this->assertSame(['1-normal-am' => '08:00–11:00', '1-normal-pm' => '', '2-normal-am' => '', '2-normal-pm' => '13:00–16:00'], $row['slots']);
    }

    public function test_people_and_hours_that_need_a_look(): void
    {
        NhanVien::create(['name' => 'Lê Thị Bình']);
        NhanVien::create(['name' => 'Người Nghỉ', 'left_on' => '2026-01-01']);
        $rows = $this->preview(['Mã CC', 'Họ tên', 'T2 sáng', 'T2 chiều'], [
            ['11', 'Ai Khác', '07:00-11:00'], ['', 'Lê Thị Bình', '07:00-11:00'], ['', 'Người Nghỉ', '07:00-11:00'], ['12', '', '11:00-07:00'], ['12', '', 'sáng mai', '25:00-26:00'],
        ])->assertOk()->json('rows');
        $this->assertSame([null, null, null], array_column(array_slice($rows, 0, 3), 'employee_id'));
        $this->assertStringContainsString('khác tên', $rows[0]['note']);
        $this->assertStringContainsString('trùng tên', $rows[1]['note']);
        $this->assertStringContainsString('Không tìm thấy', $rows[2]['note']);
        $this->assertSame([1, 2], [count($rows[3]['errors']), count($rows[4]['errors'])]);

        $this->preview(['Họ tên', 'Ghi chú'], [['A', 'b']])->assertJsonValidationErrors('file');
        $this->preview(['Họ tên', 'T2 sáng'], [])->assertJsonValidationErrors('file');
        $this->upload('không phải excel')->assertJsonValidationErrors('file');
        $this->upload("PK\x03\x04hỏng")->assertJsonValidationErrors('file');
    }

    public function test_save_keeps_what_the_file_does_not_mention(): void
    {
        $this->save([['employee_id' => $this->an->id, 'slots' => ['1-normal-am' => '07:30–11:30', '2-normal-am' => '08:00–11:00', '1-normal-pm' => null]]])->assertOk();
        $this->assertSame(['1-normal-am' => '07:30–11:30', '2-normal-am' => '08:00–11:00'], $this->slots($this->an));
        $this->assertCount(2, $this->slots($this->binh));

        // Chồng giờ với buổi đang có trên web thì không lưu ai cả.
        $this->save([['employee_id' => $this->an->id, 'slots' => ['1-normal-am' => null]], ['employee_id' => $this->binh->id, 'slots' => ['1-normal-am' => '07:00–14:00']]])->assertJsonValidationErrors('rows');
        $this->assertCount(2, $this->slots($this->an));
        foreach ([['1-normal-am' => '7-11'], ['9-normal-am' => '07:00–11:00'], ['1-normal-am' => '11:00–07:00'], ['1-normal-am' => "07:00–11:00\n"]] as $slots) {
            $response = $this->save([['employee_id' => $this->an->id, 'slots' => $slots]]);
            str_ends_with((string) reset($slots), "\n") || $response->assertUnprocessable();
        }
        $this->save([['employee_id' => $this->an->id, 'slots' => ['1-normal-am' => null]], ['employee_id' => $this->an->id, 'slots' => ['1-normal-am' => null]]])->assertUnprocessable();

        $this->signIn($this->account('employee'));
        $this->save([['employee_id' => $this->an->id, 'slots' => ['1-normal-am' => null]]])->assertForbidden();
        $this->get("/api/schedules/{$this->period->id}/template")->assertForbidden();
    }
}
