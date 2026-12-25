@extends('layout')
@section('title', 'Máy chấm công')
@section('content')
<div class="table"><table>
  <thead><tr><th>Tên</th><th>Loại</th><th>Địa chỉ</th><th>Serial</th><th>Tải gần nhất</th><th></th></tr></thead>
  <tbody>
  @forelse ($devices as $d)
    <tr>
      <td>{{ $d->name }} @unless ($d->enabled) <span class="muted">(tắt tự tải)</span> @endunless</td>
      <td>{{ $drivers[$d->driver] ?? $d->driver }}</td>
      <td>{{ $d->host }}:{{ $d->port }}</td>
      <td>{{ $d->serial_number }}</td>
      <td>{{ $d->last_sync_at?->format('d/m/Y H:i') }} @if ($d->last_error) <div class="error">{{ $d->last_error }}</div> @endif</td>
      <td>
        <form class="inline" method="post">@csrf
          <button formaction="{{ route('devices.sync', $d) }}">Tải dữ liệu</button>
          <button class="alt" formaction="{{ route('devices.test', $d) }}">Thử kết nối</button>
        </form>
        <a href="{{ route('devices.edit', $d) }}">Sửa</a>
      </td>
    </tr>
  @empty
    <tr><td colspan="6">Chưa khai báo máy nào.</td></tr>
  @endforelse
  </tbody>
</table></div>

<h2>{{ $form->exists ? 'Sửa máy' : 'Thêm máy' }}</h2>
<form class="row" method="post" action="{{ $form->exists ? route('devices.update', $form) : route('devices.store') }}">
  @csrf @if ($form->exists) @method('PUT') @endif
  <label>Tên máy<input name="name" value="{{ old('name', $form->name) }}" required maxlength="100"></label>
  <label>Loại máy<select name="driver">@foreach ($drivers as $key => $label)<option value="{{ $key }}" @selected(old('driver', $form->driver) === $key)>{{ $label }}</option>@endforeach</select></label>
  <label>IP hoặc tên miền<input name="host" value="{{ old('host', $form->host) }}" required maxlength="255"></label>
  <label>Cổng<input type="number" name="port" value="{{ old('port', $form->port) }}" required min="1" max="65535"></label>
  <label>Số máy<input type="number" name="machine_number" value="{{ old('machine_number', $form->machine_number) }}" required min="1" max="255"></label>
  <label>Mật khẩu kết nối<input type="password" name="comm_password" inputmode="numeric" autocomplete="off" placeholder="{{ $form->exists ? 'giữ nguyên' : 'không có' }}"></label>
  <label>Tự tải định kỳ<input type="checkbox" name="enabled" value="1" @checked($errors->any() ? old('enabled') : $form->enabled)></label>
  <button>Lưu</button>
</form>

@if ($devices->isNotEmpty())
<h2>Nhập file attlog.dat từ USB</h2>
<form class="row" method="post" enctype="multipart/form-data" action="{{ route('devices.import') }}">
  @csrf
  <label>Dữ liệu của máy<select name="device_id">@foreach ($devices as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>
  <label>File<input type="file" name="file" accept=".dat,.txt" required></label>
  <button>Nhập</button>
</form>
@endif
@endsection
