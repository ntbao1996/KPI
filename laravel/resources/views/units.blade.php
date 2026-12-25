@extends('layout')
@section('title', 'Số lượt chấm mỗi ngày')
@section('content')
<p class="muted">Lấy theo từng người trước, rồi nhóm, rồi khoa/phòng. Không đặt ở đâu thì là 4 lượt.</p>
<form method="post" action="{{ route('units.update') }}">
  @csrf @method('PUT')
  @foreach ($units as $key => [$title, $items])
  <h2>{{ $title }}</h2>
  <div class="table"><table><tbody>
  @forelse ($items as $u)
    <tr><td>{{ $u->name }}</td><td><select name="{{ $key }}[{{ $u->id }}]" aria-label="{{ $u->name }}"><option value="">Không đặt</option>@foreach ([2, 4] as $n)<option value="{{ $n }}" @selected($u->punches_per_day === $n)>{{ $n }} lượt</option>@endforeach</select></td></tr>
  @empty
    <tr><td>Chưa có.</td></tr>
  @endforelse
  </tbody></table></div>
  @endforeach
  <p><button>Lưu</button></p>
</form>
@endsection
