<?php // Phần của tôi ở trang Thông báo: số liệu tháng. Lịch tháng ở lich_thang.php.?>
<template x-if="view === 'mine' && me?.employee"><div>
  <p class="who"><strong x-text="me.employee.name"></strong> <span class="muted" x-text="[me.employee.code && `Mã ${me.employee.code}`, me.employee.job_title, me.employee.department].filter(Boolean).join(', ')"></span>
    <span class="tag mau-xam" x-show="me.closed">Tháng đã chốt</span></p>
  <p class="msg warn" x-show="!me.result" x-text="me.closed ? 'Tháng này đã chốt và không có công của bạn.' : 'Bạn chưa có mã chấm công nên chưa tính được công. Nhờ nhân sự ghép mã.'"></p>
  <template x-if="me.result"><div class="tiles">
    <section class="tile now" x-show="me.today.startsWith(me.month)">
      <h2 x-text="`Hôm nay, ${weekday(me.today)} ${dmy(me.today)}`"></h2>
      <template x-for="t in plan(me.today)" :key="t"><div x-text="t"></div></template>
      <p><span class="muted">Đã chấm:</span> <strong x-text="me.days[me.today]?.punches.join(', ') || 'chưa có lượt nào'"></strong></p>
      <small x-show="me.synced_at" x-text="`Lấy từ máy chấm công lúc ${me.synced_at?.slice(11, 16)} ${dmy(me.synced_at)}`"></small>
    </section>
    <section class="tile">
      <h2>Giờ công</h2>
      <p class="big"><strong x-text="h(me.result.total)"></strong> <span x-text="`/ ${h(me.result.standard)} giờ`"></span></p>
      <progress :max="me.result.standard || 1" :value="me.result.total" aria-label="Giờ công so với mức chuẩn của tháng"></progress>
      <small x-text="me.result.excess === null ? 'So với mức chuẩn cả tháng' : me.result.excess ? `Vượt mức ${h(me.result.excess)} giờ` : me.result.shortage_left ? `Còn thiếu ${h(me.result.shortage_left)} giờ` : 'Đủ mức chuẩn'"></small>
    </section>
    <template x-for="t in tiles()" :key="t.name"><section class="tile">
      <h2 x-text="t.name"></h2>
      <p class="big" :class="{ bad: t.bad }"><strong x-text="t.value"></strong> <span x-text="t.unit"></span></p>
      <small x-text="t.note"></small>
    </section></template>
  </div></template>
</div></template>
