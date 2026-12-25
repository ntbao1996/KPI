@extends('layout')
@section('title', 'Lịch làm việc')
@section('content')
@if ($period)
<form class="row" method="get" action="{{ route('schedules.index') }}">
  <label>Đợt lịch<select name="period">@foreach ($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->starts_on->format('d/m/Y') }}: {{ $p->name }}</option>@endforeach</select></label>
  <button>Xem</button>
</form>
<p class="muted">Áp dụng từ {{ $period->starts_on->format('d/m/Y') }} đến khi có đợt sau. Tổng giờ tuần chưa trừ buổi nghỉ và không gồm thứ Sáu không mổ.</p>
<div class="table wide"><table>
  <thead><tr><th>Tên</th><th>Nhóm</th>@foreach ($rows as [, , $label])<th>{{ $label }}</th>@endforeach<th>Giờ/tuần</th></tr></thead>
  <tbody>
  @foreach ($employees as $e)
    @php $slots = $e->schedules->keyBy(fn ($s) => $s->slot()); @endphp
    <tr>
      <td><a href="{{ route('schedules.edit', [$period, $e]) }}">{{ $e->name }}</a></td><td>{{ $e->workGroup?->name }}</td>
      @foreach ($rows as [$weekday, $kind])<td>@foreach (['am', 'pm'] as $session)<div>{{ $slots->get("$weekday-$kind-$session")?->label() ?? '-' }}</div>@endforeach</td>@endforeach
      <td>{{ round($e->schedules->where('kind', 'normal')->sum(fn ($s) => $s->ends_min - $s->starts_min) / 60, 2) }}</td>
    </tr>
  @endforeach
  </tbody>
</table></div>
@else
<p>Chưa có đợt lịch nào.</p>
@endif
<h2>Thêm đợt lịch</h2>
<form class="row" method="post" action="{{ route('schedules.store') }}">
  @csrf
  <label>Tên đợt<input name="name" value="{{ old('name') }}" required maxlength="150"></label>
  <label>Áp dụng từ<input type="date" name="starts_on" value="{{ old('starts_on') }}" required></label>
  <label>Chép lịch từ<select name="copy_from"><option value="">Để trống</option>@foreach ($periods as $p)<option value="{{ $p->id }}" @selected(old('copy_from', $period?->id) == $p->id)>{{ $p->name }}</option>@endforeach</select></label>
  <button>Thêm</button>
</form>
@endsection
