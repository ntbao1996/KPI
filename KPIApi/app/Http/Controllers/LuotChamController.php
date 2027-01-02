<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LuotChamController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to, $q, $show] = $this->filters($request);

        $page = $this->query($from, $to, $q, $show)->paginate(min(max($request->integer('per_page', 20), 1), 500));

        return response()->json([
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'q' => $q, 'show' => $show, 'self' => $request->user()->employee_id,
            'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'punches' => $page->items(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to, $q, $show] = $this->filters($request);

        return response()->streamDownload(function () use ($from, $to, $q, $show) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, ['Ngày', 'Giờ', 'Mã', 'Tên', 'Phòng ban', 'Máy', 'Vào/ra', 'Xác thực', 'Chấm bù', 'Giờ máy ghi', 'Lý do', 'Người chấm bù', 'Người hủy'], escape: '');
            foreach ($this->query($from, $to, $q, $show)->cursor() as $p) {
                fputcsv($out, [
                    substr($p->punched_at, 0, 10), substr($p->punched_at, 11),
                    ...array_map($this->safe(...), [$p->code, $p->name, $p->department, $p->device]),
                    $p->in_out_mode, $p->verify_mode,
                    $p->correction_id === null ? '' : ($p->original_at === null ? 'Chấm bù' : 'Chỉnh giờ'), substr($p->original_at ?? '', 11),
                    ...array_map($this->safe(...), [$p->reason, $p->created_by_name, $p->cancelled_by_name]),
                ], escape: '');
            }
            fclose($out);
        }, "chamcong_{$from->format('Ymd')}_{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{Carbon, Carbon, string, string} */
    private function filters(Request $request): array
    {
        $date = fn (string $key) => Carbon::hasFormat($request->string($key)->value(), 'Y-m-d')
            ? Carbon::createFromFormat('!Y-m-d', $request->string($key)->value()) : null;
        $to = $date('to') ?? today();

        return [$date('from') ?? $to->copy()->subDays(7), $to, $request->string('q')->trim()->value(), in_array($request->query('show'), ['fixed', 'cancelled'], true) ? $request->query('show') : ''];
    }

    /** show: trống là mọi lượt đang dùng để tính công; fixed là chấm bù và chỉnh giờ; cancelled là các lần đã hủy. */
    private function query(Carbon $from, Carbon $to, string $q, string $show): Builder
    {
        $end = $to->copy()->addDay();
        $rows = DB::table('punch_corrections as fix')
            ->leftJoin('punches as p', 'p.id', '=', 'fix.punch_id')->leftJoin('users as account', 'account.employee_id', '=', 'fix.employee_id')
            ->where('fix.punched_at', '>=', $from)->where('fix.punched_at', '<', $end)
            ->whereNull('fix.cancelled_at', not: $show === 'cancelled')
            ->select('p.id', 'p.device_id', 'fix.employee_id', 'account.device_name', 'fix.punched_at', 'p.in_out_mode', 'p.verify_mode',
                'fix.id as correction_id', 'fix.original_at', 'fix.reason', 'fix.created_by', 'fix.created_at', 'fix.cancelled_by', 'fix.cancelled_at')
            ->selectRaw('coalesce(p.code, account.code) as code');
        if ($show === '') {
            $rows->unionAll(DB::table('punches as p')->leftJoin('users as account', 'account.code', '=', 'p.code')
                ->where('p.punched_at', '>=', $from)->where('p.punched_at', '<', $end)
                ->whereNotExists(fn ($w) => $w->from('punch_corrections as x')->whereColumn('x.punch_id', 'p.id')->whereNull('x.cancelled_at'))
                ->select('p.id', 'p.device_id', 'account.employee_id', 'account.device_name', 'p.punched_at', 'p.in_out_mode', 'p.verify_mode')
                ->selectRaw('null as correction_id, null as original_at, null as reason, null as created_by, null as created_at, null as cancelled_by, null as cancelled_at, p.code'));
        }

        return DB::query()->fromSub($rows, 'r')
            ->leftJoin('employees', 'employees.id', '=', 'r.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->leftJoin('devices', 'devices.id', '=', 'r.device_id')
            ->leftJoin('users as maker', 'maker.id', '=', 'r.created_by')
            ->leftJoin('users as canceller', 'canceller.id', '=', 'r.cancelled_by')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('r.code', $q)->orWhereLike('employees.name', "%{$q}%")->orWhereLike('r.device_name', "%{$q}%")))
            ->orderByDesc('r.punched_at')->orderByDesc('r.id')->orderByDesc('r.correction_id')
            ->select('r.*', 'departments.name as department', 'devices.name as device', 'maker.name as created_by_name', 'canceller.name as cancelled_by_name')
            ->selectRaw('coalesce(employees.name, r.device_name) as name');
    }

    /** Chặn Excel hiểu nội dung thành công thức. */
    private function safe(?string $s): string
    {
        return preg_match('/^[=+\-@\t\r]/', $s ?? '') ? "'{$s}" : $s ?? '';
    }
}
