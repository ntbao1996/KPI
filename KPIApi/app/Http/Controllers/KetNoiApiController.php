<?php

namespace App\Http\Controllers;

use App\KetNoiApi\LoiKetNoiApi;
use App\KetNoiApi\TaiNguoiNgoai;
use App\Models\KetNoiApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Cấu hình kết nối tới hệ thống khác. */
class KetNoiApiController extends Controller
{
    public function show(): JsonResponse
    {
        $connection = KetNoiApi::current();

        return response()->json(['connection' => $connection->makeHidden(['id', 'created_at', 'updated_at']), 'saved' => $connection->exists]);
    }

    public function update(Request $request): JsonResponse
    {
        $url = ['required', 'string', 'max:500', 'url:http,https', 'not_regex:/[@#]/'];
        $field = ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.-]+$/'];
        $path = ['string', 'max:100', 'regex:/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/'];
        $data = $request->validate([
            'login_url' => $url, 'login_format' => 'required|in:json,form', 'username_field' => $field, 'password_field' => [...$field, 'different:username_field'],
            'username' => 'required|string|max:150', 'password' => 'nullable|string|max:255',
            'token_path' => ['required', ...$path], 'token_header' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'], 'token_prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'list_url' => $url, 'list_method' => 'required|in:GET,POST', 'list_path' => ['nullable', ...$path],
            'timeout' => 'required|integer|between:5,60', 'enabled' => 'required|boolean',
        ], ['not_regex' => 'Ô :attribute không được chứa @ hoặc #; tài khoản và mật khẩu điền ở ô riêng.', 'regex' => 'Ô :attribute có ký tự không hợp lệ.'], [
            'login_url' => 'địa chỉ đăng nhập', 'login_format' => 'kiểu gửi', 'username_field' => 'tên trường tài khoản', 'password_field' => 'tên trường mật khẩu', 'username' => 'tài khoản', 'password' => 'mật khẩu',
            'token_path' => 'vị trí token', 'token_header' => 'header gửi token', 'token_prefix' => 'chữ đứng trước token', 'list_url' => 'địa chỉ danh sách', 'list_method' => 'cách gọi', 'list_path' => 'vị trí danh sách', 'timeout' => 'thời gian chờ', 'enabled' => 'trạng thái',
        ]);
        $connection = KetNoiApi::current();
        $before = $connection->exists ? $connection->origins() : null;
        $password = $data['password'] ?? null;
        unset($data['password']);
        $connection->fill(['token_prefix' => null, 'list_path' => null, ...$data]);
        if ($password === null && $before !== $connection->origins()) {
            throw ValidationException::withMessages(['password' => $before === null ? 'Chưa nhập mật khẩu.' : 'Đã đổi sang máy chủ khác nên phải nhập lại mật khẩu, để mật khẩu cũ không bị gửi nhầm nơi.']);
        }
        $password === null || $connection->password = $password;
        $connection->last_error = null;
        $connection->save();

        return response()->json(['message' => 'Đã lưu kết nối.']);
    }

    /** Đăng nhập và tải thử, không lưu ai. */
    public function test(TaiNguoiNgoai $client): JsonResponse
    {
        try {
            $source = $client->fetch(KetNoiApi::current());
        } catch (LoiKetNoiApi $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $people = collect($source->people);
        $labels = ['staff_code' => 'manv', 'username' => 'tendangnhap', 'position' => 'chucvu', 'department_code' => 'makhoa'];
        $empty = array_filter($labels, fn ($column) => $people->whereNotNull($column)->isEmpty(), ARRAY_FILTER_USE_KEY);

        return response()->json(['message' => "Kết nối được. Danh sách có {$people->count()} người, {$people->where('is_locked', true)->count()} người đang bị khóa, {$people->whereNotNull('staff_code')->count()} người có mã nhân viên."
            .($source->skipped ? " {$source->skipped} dòng thiếu mã hoặc tên sẽ bị bỏ qua." : '').($empty ? ' Không có dữ liệu ở trường: '.implode(', ', $empty).'.' : '').' Chưa lưu ai.']);
    }
}
