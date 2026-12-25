@extends('layout')
@section('title', 'Dữ liệu chấm công')
@section('content')
<form class="row" method="get" action="{{ route('punches.index') }}">
  <label>Từ ngày<input type="date" name="from" value="{{ $from->format('Y-m-d') }}"></label>
  <label>Đến ngày<input type="date" name="to" value="{{ $to->format('Y-m-d') }}"></label>
  <label>Mã hoặc tên<input name="q" value="{{ $q }}"></label>
  <button>Xem</button>
  <button class="alt" formaction="{{ route('punches.export') }}">Xuất CSV</button>
</form>
<p class="muted">{{ $punches->total() }} lượt chấm công</p>
<div class="table"><table>
  <thead><tr><th>Ngày</th><th>Giờ</th><th>Mã</th><th>Tên</th><th>Phòng ban</th><th>Máy</th><th>Mã vào/ra</th><th>Mã xác thực</th></tr></thead>
  <tbody>
  @forelse ($punches as $p)
    <tr><td>{{ $p->punched_at->format('d/m/Y') }}</td><td>{{ $p->punched_at->format('H:i:s') }}</td><td>{{ $p->code }}</td><td>{{ $p->name }}</td><td>{{ $p->department }}</td><td>{{ $p->device }}</td><td>{{ $p->in_out_mode }}</td><td>{{ $p->verify_mode }}</td></tr>
  @empty
    <tr><td colspan="8">Chưa có dữ liệu trong khoảng này. Vào mục Máy chấm công để tải.</td></tr>
  @endforelse
  </tbody>
</table></div>
<p>
  @if ($punches->previousPageUrl()) <a href="{{ $punches->previousPageUrl() }}">Trang trước</a> @endif
  @if ($punches->nextPageUrl()) <a href="{{ $punches->nextPageUrl() }}">Trang sau</a> @endif
</p>
@endsection
