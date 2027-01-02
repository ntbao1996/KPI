<?php

namespace App\Http\Controllers;

use App\Services\MocTreService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Nút Quy tắc trễ, Quy tắc sớm ở trang Đi trễ, về sớm; kind là late hoặc early. */
class MocTreController extends Controller
{
    /** Ai xem được trang cũng thấy các mức đang dùng; các lần đổi chỉ trả cho người sửa được. */
    public function show(Request $request, MocTreService $rules, string $kind): JsonResponse
    {
        $history = $rules->history($kind);

        return response()->json([
            'today' => MocTreService::on($kind, today()->format('Y-m-d'), $history), 'colors' => MocTreService::COLORS, 'counts' => MocTreService::COUNTS,
            'history' => $request->user()->mayDo('timesheets.rules') ? array_reverse($history) : [],
        ]);
    }

    public function update(Request $request, MocTreService $rules, string $kind): JsonResponse
    {
        $label = $kind === 'late' ? 'đi trễ' : 'về sớm';
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'levels' => ['bail', 'required', 'array', 'list', 'max:10', $this->adjoining(...)],
            'levels.*.name' => 'required|string|max:30|distinct:ignore_case',
            'levels.*.from' => 'required|integer|between:1,1440',
            'levels.*.to' => 'nullable|integer|between:1,1440',
            'levels.*.color' => ['required', 'string', 'regex:/^(#[0-9a-f]{6}|'.implode('|', array_keys(MocTreService::COLORS)).')$/D'],
            'levels.*.count' => ['required', Rule::in(array_keys(MocTreService::COUNTS))],
        ], ['distinct' => 'Hai mức không được trùng tên.'], ['from' => 'áp dụng từ ngày', 'levels' => "các mức {$label}",
            'levels.*.name' => 'tên mức', 'levels.*.from' => 'từ phút', 'levels.*.to' => 'đến phút', 'levels.*.color' => 'màu', 'levels.*.count' => 'tính điểm']);
        $levels = array_map(fn ($l) => ['name' => $l['name'], 'from' => (int) $l['from'], 'to' => isset($l['to']) ? (int) $l['to'] : null] + Arr::only($l, ['color', 'count']), $data['levels']);
        $rules->save($request->user(), $kind, $data['from'], $levels);

        return response()->json(['message' => 'Đã lưu '.count($levels)." mức {$label}, áp dụng từ ".Carbon::parse($data['from'])->format('d/m/Y').'.']);
    }

    /** Các mức phải nối liền nhau và mức cuối không có giới hạn trên, để không lần nào bị sót. */
    private function adjoining(string $attribute, mixed $levels, Closure $fail): void
    {
        $number = fn (mixed $value) => is_numeric($value) ? (int) $value : null;
        foreach ($levels as $i => $level) {
            $name = 'Mức '.($i + 1);
            [$from, $to, $next] = [$number($level['from'] ?? null), $number($level['to'] ?? null), $levels[$i + 1] ?? null];
            match (true) {
                $next === null && $to !== null => $fail("{$name} là mức cuối nên để trống ô Đến phút, để không sót lần có số phút lớn hơn."),
                $next !== null && $to === null => $fail("{$name} chưa có Đến phút."),
                $to !== null && $from !== null && $to < $from => $fail("{$name}: Đến phút không được nhỏ hơn Từ phút."),
                $next !== null && $number($next['from'] ?? null) !== $to + 1 => $fail("{$name} và mức kế tiếp phải liền nhau, không hở và không chồng."),
                default => null,
            };
        }
    }
}
