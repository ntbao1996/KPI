@extends('layout')
@section('title', 'Nhân viên')
@section('content')
<p class="muted">Nhân viên được thêm tự động khi tải từ máy. Tên sửa ở đây không bị máy ghi đè.</p>
<div class="table"><table>
  <thead><tr><th>Mã chấm công</th><th>Tên</th><th>Phòng ban</th><th></th></tr></thead>
  <tbody>
  @forelse ($employees as $e)
    <tr>
      <td>{{ $e->code }}</td>
      <td><input form="e{{ $e->id }}" name="name" value="{{ $e->name }}" maxlength="150" aria-label="Tên"></td>
      <td><input form="e{{ $e->id }}" name="department" value="{{ $e->department }}" maxlength="100" aria-label="Phòng ban"></td>
      <td><form id="e{{ $e->id }}" method="post" action="{{ route('employees.update', $e) }}">@csrf @method('PUT')<button class="alt">Lưu</button></form></td>
    </tr>
  @empty
    <tr><td colspan="4">Chưa có nhân viên.</td></tr>
  @endforelse
  </tbody>
</table></div>
@endsection
