@extends('layout')
@section('title', "Lịch của {$e->name}")
@section('content')
<p class="muted">{{ $period->name }}. Để trống cả hai ô nếu nghỉ buổi đó.</p>
<form method="post" action="{{ route('schedules.update', [$period, $e]) }}">
  @csrf @method('PUT')
  <div class="table"><table>
    <thead><tr><th></th><th>Sáng</th><th>Chiều</th></tr></thead>
    <tbody>
    @foreach ($rows as [$weekday, $kind, $label])
      <tr><th>{{ $label }}</th>
      @foreach (['am' => 'sáng', 'pm' => 'chiều'] as $session => $name)
        @php $key = "$weekday-$kind-$session"; $s = $slots->get($key); @endphp
        <td>
          <input type="time" name="s[{{ $key }}][from]" value="{{ old("s.$key.from", $s ? \App\Models\Schedule::clock($s->starts_min) : '') }}" aria-label="{{ $label }} {{ $name }}, từ"> –
          <input type="time" name="s[{{ $key }}][to]" value="{{ old("s.$key.to", $s ? \App\Models\Schedule::clock($s->ends_min) : '') }}" aria-label="{{ $label }} {{ $name }}, đến">
        </td>
      @endforeach
      </tr>
    @endforeach
    </tbody>
  </table></div>
  <p><button>Lưu</button> <a href="{{ route('schedules.index', ['period' => $period->id]) }}">Về bảng lịch</a></p>
</form>
@endsection
