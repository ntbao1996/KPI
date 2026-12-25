<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title') - Chấm công</title>
  <link rel="stylesheet" href="{{ asset('site.css') }}">
</head>
<body>
  <nav><strong>Chấm công</strong><a href="{{ route('punches.index') }}">Dữ liệu</a><a href="{{ route('employees.index') }}">Nhân viên</a><a href="{{ route('schedules.index') }}">Lịch làm việc</a><a href="{{ route('devices.index') }}">Máy chấm công</a></nav>
  <main>
    <h1>@yield('title')</h1>
    @if (session('ok')) <p class="msg ok">{{ session('ok') }}</p> @endif
    @if (session('error')) <p class="msg error">{{ session('error') }}</p> @endif
    @foreach ($errors->all() as $e) <p class="msg error">{{ $e }}</p> @endforeach
    @yield('content')
  </main>
</body>
</html>
