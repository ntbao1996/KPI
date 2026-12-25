@extends('layout')
@section('title', 'Nhân viên')
@section('content')
@if ($unknownCodes->isNotEmpty())
<details class="msg warn" @if ($show === 'unidentified') open @endif>
  <summary>{{ $unknownCodes->count() }} mã có lượt chấm nhưng chưa biết của ai</summary>
  <p>Mở nhân viên tương ứng rồi điền mã vào ô "Mã chấm công".</p>
  <ul>@foreach ($unknownCodes as $u)<li>Mã <strong>{{ $u->code }}</strong>{{ $u->name ? ", tên trên máy: {$u->name}" : '' }}, {{ $u->total }} lượt, gần nhất {{ \Illuminate\Support\Carbon::parse($u->last_at)->format('d/m/Y H:i') }}</li>@endforeach</ul>
</details>
@endif
<form class="row" method="get" action="{{ route('employees.index') }}">
  <label>Mã hoặc tên<input name="q" value="{{ $q }}"></label>
  <label>Hiện<select name="show">@foreach ($filters as $key => $label)<option value="{{ $key }}" @selected($show === $key)>{{ $label }}</option>@endforeach</select></label>
  <button>Xem</button>
</form>
<p class="muted">{{ $employees->count() }} người. <a href="{{ route('units.index') }}">Số lượt chấm theo đơn vị</a></p>
<div class="table"><table>
  <thead><tr><th>Mã chấm công</th><th>Tên</th><th>Khoa/phòng</th><th>Nhóm</th><th>Lượt/ngày</th><th>Người chấm ABC</th><th></th></tr></thead>
  <tbody>
  @forelse ($employees as $e)
    <tr>
      <td>@if ($e->code) {{ $e->code }} @else <span class="muted">chưa có</span> @endif</td>
      <td>{{ $e->name ?: '(không tên)' }} @if ($e->left_on) <span class="muted">nghỉ từ sau {{ $e->left_on->format('d/m/Y') }}</span> @endif</td>
      <td>{{ $e->department?->name }}</td>
      <td>{{ $e->workGroup?->name }}</td>
      <td>{{ $e->dailyPunches() }}</td>
      <td>{{ $e->evaluator?->name }}</td>
      <td><a href="{{ route('employees.edit', $e) }}">Sửa</a></td>
    </tr>
  @empty
    <tr><td colspan="7">Không có nhân viên phù hợp.</td></tr>
  @endforelse
  </tbody>
</table></div>
@endsection
