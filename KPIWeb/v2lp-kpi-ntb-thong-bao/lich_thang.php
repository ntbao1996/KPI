<?php // Phần của tôi ở trang Thông báo: lịch tháng và chi tiết ngày đang chọn.?>
<template x-if="view === 'mine' && me?.result"><div>
  <h2 x-text="`Chấm công từng ngày, tháng ${me.month.split('-').reverse().join('/')}`"></h2>
  <div class="my-month">
    <div>
      <div class="month-grid">
        <template x-for="d in ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN']" :key="d"><b x-text="d"></b></template>
        <template x-for="n in blanksBefore" :key="`trong-${n}`"><span></span></template>
        <template x-for="d in calendar" :key="d.date"><button type="button" :class="[d.state, d.date === me.today ? 'today' : '']" :aria-pressed="d.date === day" :aria-label="`${dmy(d.date)}: ${d.text || 'không có lịch'}${d.duty ? `, ${d.duty}` : ''}`" @click="day = d.date">
          <strong x-text="+d.date.slice(8)"></strong><small x-text="d.text"></small><i x-show="d.duty" x-text="d.duty"></i>
        </button></template>
      </div>
      <p class="month-key"><span class="ok">Đủ lượt</span><span class="fault">Trễ, sớm</span><span class="bad">Thiếu lượt, vắng</span><span class="leave">Nghỉ</span><span class="next">Lịch sắp tới</span></p>
<?php require __DIR__.'/../app/chu_thich.php' ?>
    </div>
    <section class="tile" aria-live="polite">
      <h2 x-text="`${weekday(day)} ${dmy(day)}`"></h2>
      <template x-for="[label, value, bad] in facts()" :key="label"><p class="fact"><span class="muted" x-text="label"></span><span :class="{ error: bad }" x-text="value"></span></p></template>
      <p class="acts">
        <template x-for="x in data.rows.filter((x) => x.date === day && !x.decision && !x.reason)" :key="x.session + x.kind"><button type="button" class="alt" :disabled="busy" @click="openBox(x, 'reply')" data-icon="gui" x-text="`Phản hồi ${x.kind === 'late' ? 'trễ' : 'sớm'} ${x.session === 'am' ? 'sáng' : 'chiều'}`"></button></template>
        <a x-show="incomplete" :href="pageUrl({ page: 'don_tu', month: me.month })" data-icon="ds" title="Gửi đơn bổ sung giờ hoặc đơn nghỉ">Gửi đơn</a>
      </p>
    </section>
  </div>
</div></template>
