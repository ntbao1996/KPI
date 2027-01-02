<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Danh mục gồm tên và số lượt chấm mỗi ngày. Khoa phòng và chức danh làm giống nhau, chỉ khác bảng. */
abstract class DanhMucController extends Controller
{
    /** @var class-string<Model> */
    protected const TABLE_MODEL = '';

    /** Tên gọi trong thông báo. */
    protected const LABEL = '';

    /** Quan hệ còn dùng dòng này thì không cho xóa => cách nói, kèm số lượng. */
    protected const USED_BY = ['employees' => 'nhân viên'];

    public function index(): JsonResponse
    {
        return response()->json(['rows' => static::TABLE_MODEL::withCount(array_keys(static::USED_BY))->orderBy('name')->get()->makeHidden(['created_at', 'updated_at'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $row = static::TABLE_MODEL::create($this->validated($request));

        return response()->json(['message' => "Đã thêm {$row->name}."], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $row = static::TABLE_MODEL::findOrFail($id);
        $row->update($this->validated($request, $id));

        return response()->json(['message' => "Đã lưu {$row->name}."]);
    }

    /** Xóa hết hoặc không xóa dòng nào. */
    public function destroyMany(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => 'required|array|max:1000', 'ids.*' => 'integer|distinct'], ['ids.required' => 'Chưa chọn dòng nào.'], ['ids' => static::LABEL, 'ids.*' => static::LABEL])['ids'];
        $names = DB::transaction(function () use ($ids) {
            $rows = static::TABLE_MODEL::whereKey($ids)->lockForUpdate()->withCount(array_keys(static::USED_BY))->orderBy('name')->get();
            $rows->count() === count($ids) || $this->fail('Có dòng không còn trong danh mục. Tải lại trang rồi thử lại.');
            $used = $rows->map(function (Model $row) {
                $why = [];
                foreach (static::USED_BY as $relation => $label) {
                    $count = $row->{Str::snake($relation).'_count'};
                    $count && $why[] = "{$count} {$label}";
                }

                return $why ? "{$row->name} (".implode(', ', $why).')' : null;
            })->filter();
            $used->isEmpty() || $this->fail('Chưa xóa dòng nào, vì đang được dùng: '.$used->implode('; ').'.');
            static::TABLE_MODEL::whereKey($ids)->delete();

            return $rows->pluck('name')->all();
        });
        Log::channel('thao_tac')->info('Xóa '.static::LABEL, ['user' => $request->user()->username, 'names' => $names]);

        return response()->json(['message' => 'Đã xóa '.count($names).' '.static::LABEL.'.']);
    }

    private function validated(Request $request, ?int $id = null): array
    {
        is_string($request->input('name')) && $request->merge(['name' => Str::squish($request->input('name'))]);
        $unique = Rule::unique((new (static::TABLE_MODEL))->getTable())->ignore($id);

        return $request->validate(['name' => ['required', 'string', 'max:120', $unique], 'punches_per_day' => 'nullable|in:2,4'] + $this->moreRules(),
            ['name.unique' => 'Tên này đã có trong danh mục.'], ['name' => 'tên', 'punches_per_day' => 'số lượt chấm']);
    }

    /** Ô riêng của từng danh mục. */
    protected function moreRules(): array
    {
        return [];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ids' => $message]);
    }
}
