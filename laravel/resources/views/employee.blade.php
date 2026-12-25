@extends('layout')
@section('title', $e->name ?: "Mã {$e->code}")
@section('content')
<form class="grid" method="post" action="{{ route('employees.update', $e) }}">
  @csrf @method('PUT')
  <label>Họ tên<input name="name" value="{{ old('name', $e->name) }}" required maxlength="150"></label>
  <label>Mã chấm công<input name="code" value="{{ old('code', $e->code) }}" maxlength="50"></label>
  <label>Tên gọi<input name="nickname" value="{{ old('nickname', $e->nickname) }}" maxlength="50"></label>
  <label>Chức vụ<input name="position" value="{{ old('position', $e->position) }}" maxlength="100"></label>
  <label>Khoa/phòng<select name="department_id"><option value=""></option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $e->department_id) == $d->id)>{{ $d->name }}</option>@endforeach</select></label>
  <label>Nhóm<select name="work_group_id"><option value=""></option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('work_group_id', $e->work_group_id) == $g->id)>{{ $g->name }}</option>@endforeach</select></label>
  <label>Người chấm ABC<select name="evaluator_id"><option value=""></option>@foreach ($people as $p)<option value="{{ $p->id }}" @selected(old('evaluator_id', $e->evaluator_id) == $p->id)>{{ $p->name }}</option>@endforeach</select></label>
  <label>Số lượt chấm mỗi ngày<select name="punches_per_day"><option value="">Theo đơn vị</option>@foreach ([2, 4] as $n)<option value="{{ $n }}" @selected(old('punches_per_day', $e->punches_per_day) == $n)>{{ $n }}</option>@endforeach</select></label>
  <label>Ngày vào làm<input type="date" name="hired_on" value="{{ old('hired_on', $e->hired_on?->format('Y-m-d')) }}"></label>
  <label>Ngày làm cuối cùng<input type="date" name="left_on" value="{{ old('left_on', $e->left_on?->format('Y-m-d')) }}"></label>
  <label>Ghi chú<input name="note" value="{{ old('note', $e->note) }}" maxlength="255"></label>
  <div><button>Lưu</button> <a href="{{ route('employees.index') }}">Về danh sách</a></div>
</form>
@endsection
