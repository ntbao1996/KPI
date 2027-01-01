<?php

namespace App\Http\Controllers;

use App\Models\LuotCham;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LuotChamController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to, $q] = $this->filters($request);

        $page = $this->query($from, $to, $q)->paginate(min(max($request->integer('per_page', 20), 1), 500));

        return response()->json([
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'q' => $q,
            'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'punches' => $page->items(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to, $q] = $this->filters($request);

        return response()->streamDownload(function () use ($from, $to, $q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, ['Ngày', 'Giờ', 'Mã', 'Tên', 'Phòng ban', 'Máy', 'Vào/ra', 'Xác thực'], escape: '');
            foreach ($this->query($from, $to, $q)->cursor() as $p) {
                fputcsv($out, [
                    $p->punched_at->format('Y-m-d'), $p->punched_at->format('H:i:s'),
                    ...array_map($this->safe(...), [$p->code, $p->name, $p->department, $p->device]),
                    $p->in_out_mode, $p->verify_mode,
                ], escape: '');
            }
            fclose($out);
        }, "chamcong_{$from->format('Ymd')}_{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{Carbon, Carbon, string} */
    private function filters(Request $request): array
    {
        $date = fn (string $key) => Carbon::hasFormat($request->string($key)->value(), 'Y-m-d')
            ? Carbon::createFromFormat('!Y-m-d', $request->string($key)->value()) : null;
        $to = $date('to') ?? today();

        return [$date('from') ?? $to->copy()->subDays(7), $to, $request->string('q')->trim()->value()];
    }

    private function query(Carbon $from, Carbon $to, string $q): Builder
    {
        return LuotCham::query()
            ->leftJoin('users', 'users.code', '=', 'punches.code')
            ->leftJoin('employees', 'employees.id', '=', 'users.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->join('devices', 'devices.id', '=', 'punches.device_id')
            ->where('punched_at', '>=', $from)
            ->where('punched_at', '<', $to->copy()->addDay())
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('punches.code', $q)->orWhereLike('employees.name', "%{$q}%")->orWhereLike('users.device_name', "%{$q}%")))
            ->orderByDesc('punched_at')->orderByDesc('punches.id')
            ->select('punches.*', 'departments.name as department', 'devices.name as device')
            ->selectRaw('coalesce(employees.name, users.device_name) as name');
    }

    /** Chặn Excel hiểu nội dung thành công thức. */
    private function safe(?string $s): string
    {
        return preg_match('/^[=+\-@\t\r]/', $s ?? '') ? "'{$s}" : $s ?? '';
    }
}
