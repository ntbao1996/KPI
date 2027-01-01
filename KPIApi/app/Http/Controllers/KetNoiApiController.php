<?php

namespace App\Http\Controllers;

use App\KetNoiApi\LoiKetNoiApi;
use App\KetNoiApi\TaiTuApi;
use App\Models\KetNoiApi;
use App\Models\KhoaPhongNgoai;
use App\NhanSu\DocKhoaPhong;
use App\NhanSu\DocNhanVien;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Khai báo các API của hệ thống khác. Chỉ quản trị. */
class KetNoiApiController extends Controller
{
    private const LABELS = ['name' => 'tên API', 'type' => 'loại', 'url' => 'địa chỉ', 'network' => 'loại địa chỉ', 'timeout' => 'thời gian chờ', 'enabled' => 'trạng thái',
        'login_format' => 'kiểu gửi', 'username_field' => 'tên trường tài khoản', 'password_field' => 'tên trường mật khẩu', 'username' => 'tài khoản', 'password' => 'mật khẩu',
        'token_path' => 'vị trí token', 'token_header' => 'header gửi token', 'token_prefix' => 'chữ đứng trước token',
        'token_endpoint_id' => 'API lấy token', 'provides' => 'dữ liệu', 'method' => 'cách gọi', 'list_path' => 'vị trí danh sách'];

    public function index(): JsonResponse
    {
        return response()->json(['endpoints' => KetNoiApi::orderByDesc('type')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new KetNoiApi(['type' => $request->validate(['type' => 'required|in:token,data'], [], self::LABELS)['type']]));
    }

    /** Loại không đổi được sau khi thêm. */
    public function update(Request $request, KetNoiApi $endpoint): JsonResponse
    {
        return $this->save($request, $endpoint);
    }

    public function destroy(KetNoiApi $endpoint): JsonResponse
    {
        $users = KetNoiApi::where('token_endpoint_id', $endpoint->id)->orderBy('name')->pluck('name');
        if ($users->isNotEmpty()) {
            return response()->json(['message' => "Chưa xóa được {$endpoint->name}, đang được dùng bởi: {$users->implode(', ')}. Xóa hoặc đổi các API đó trước."], 422);
        }
        $endpoint->delete();

        return response()->json(['message' => "Đã xóa {$endpoint->name}."]);
    }

    /** Gọi thử, không lưu dữ liệu nhận được. */
    public function test(KetNoiApi $endpoint, TaiTuApi $client): JsonResponse
    {
        try {
            $message = match (true) {
                $endpoint->type === 'token' => $client->login($endpoint),
                $endpoint->provides === 'staff' => $this->describeStaff($client->staff($endpoint)),
                default => $this->describeDepartments($client->departments($endpoint)),
            };
        } catch (LoiKetNoiApi $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => "{$endpoint->name}: {$message}"]);
    }

    private function describeStaff(DocNhanVien $staff): string
    {
        $people = collect($staff->people);
        $labels = ['gender' => 'gioitinh', 'birthday' => 'ngaysinh', 'phone' => 'didong', 'job_title' => 'chucdanhnghenghiep', 'department_code' => 'makhoaphong'];
        $empty = array_filter($labels, fn ($column) => $people->whereNotNull($column)->isEmpty(), ARRAY_FILTER_USE_KEY);
        $known = KhoaPhongNgoai::pluck('code');
        $lost = $known->isEmpty() ? 0 : $people->pluck('department_code')->filter()->unique()->diff($known)->count();

        return "Nhận được {$people->count()} nhân viên.".($staff->skipped ? " {$staff->skipped} dòng thiếu mã hoặc tên sẽ bị bỏ qua." : '')
            .($empty ? ' Không có dữ liệu ở trường: '.implode(', ', $empty).'.' : '').($lost ? " {$lost} mã khoa phòng không có trong danh mục khoa phòng đã nạp." : '').' Chưa lưu gì.';
    }

    private function describeDepartments(DocKhoaPhong $departments): string
    {
        return 'Nhận được '.count($departments->departments).' khoa phòng.'.($departments->repeated ? " Đã gộp {$departments->repeated} dòng trùng khoa phòng." : '').($departments->skipped ? " {$departments->skipped} dòng thiếu mã hoặc tên sẽ bị bỏ qua." : '').' Chưa lưu gì.';
    }

    private function save(Request $request, KetNoiApi $endpoint): JsonResponse
    {
        $field = ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.-]+$/'];
        $path = ['string', 'max:100', 'regex:/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('api_endpoints')->ignore($endpoint)],
            'network' => 'required|in:internal,online',
            'url' => ['required', 'string', 'max:500', $request->input('network') === 'online' ? 'url:https' : 'url:http,https', 'not_regex:/[@#]/'],
            'timeout' => 'required|integer|between:5,60', 'enabled' => 'required|boolean', 'password' => 'nullable|string|max:255',
        ] + ($endpoint->type === 'token' ? [
            'login_format' => 'required|in:json,form', 'username_field' => $field, 'password_field' => [...$field, 'different:username_field'], 'username' => 'required|string|max:150',
            'token_path' => ['required', ...$path], 'token_header' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'], 'token_prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
        ] : [
            'token_endpoint_id' => ['required', 'integer', Rule::exists('api_endpoints', 'id')->where('type', 'token')],
            'provides' => 'required|in:departments,staff', 'method' => 'required|in:GET,POST', 'list_path' => ['nullable', ...$path],
        ]), ['url.url' => $request->input('network') === 'online' ? 'Địa chỉ online phải bắt đầu bằng https://.' : 'Địa chỉ phải bắt đầu bằng http:// hoặc https://.', 'not_regex' => 'Ô :attribute không được chứa @ hoặc #; tài khoản và mật khẩu điền ở ô riêng.', 'regex' => 'Ô :attribute có ký tự không hợp lệ.'], self::LABELS);
        $password = $data['password'] ?? null;
        unset($data['password']);
        $endpoint->fill($data + ($endpoint->type === 'token' ? ['token_prefix' => null] : ['list_path' => null]));
        $endpoint->type === 'token' ? $this->checkLogin($endpoint, $password) : $this->checkReceiver($endpoint, $password);
        $endpoint->last_error = null;
        $endpoint->save();

        return response()->json(['message' => "Đã lưu {$endpoint->name}."]);
    }

    private function checkLogin(KetNoiApi $endpoint, ?string $password): void
    {
        if ($password !== null) {
            $endpoint->password = $password;
        } elseif (! $endpoint->exists) {
            throw ValidationException::withMessages(['password' => 'Chưa nhập mật khẩu.']);
        } elseif (KetNoiApi::origin($endpoint->url) !== KetNoiApi::origin($endpoint->getOriginal('url'))) {
            throw ValidationException::withMessages(['password' => 'Đã đổi sang máy chủ khác nên phải nhập lại mật khẩu, để mật khẩu cũ không bị gửi nhầm nơi.']);
        }
    }

    /** Token chỉ gửi tới máy chủ đã cấp nó, trừ khi người dùng nhập đúng mật khẩu của API lấy token. */
    private function checkReceiver(KetNoiApi $endpoint, ?string $password): void
    {
        $login = KetNoiApi::findOrFail($endpoint->token_endpoint_id);
        $origin = KetNoiApi::origin($endpoint->url);
        $same = $endpoint->exists && ! $endpoint->isDirty('token_endpoint_id') && $origin === KetNoiApi::origin($endpoint->getOriginal('url'));
        if ($same || $origin === KetNoiApi::origin($login->url)) {
            return;
        }
        try {
            $right = $password !== null && hash_equals((string) $login->password, $password);
        } catch (DecryptException) {
            $right = false;
        }
        $right || throw ValidationException::withMessages(['password' => "Địa chỉ này nằm ở máy chủ khác với {$login->name}. Nhập đúng mật khẩu của {$login->name} để cho phép gửi token tới đó."]);
    }
}
