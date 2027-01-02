<p role="group" aria-label="Khoảng ngày"><template x-for="[key, range] in Object.entries(RANGES)" :key="key"><button type="button" :class="{ alt: !picked(key) }" :aria-pressed="picked(key)" :disabled="busy" @click="pick(key)" data-icon="lich" x-text="range[0]"></button></template></p>
<form class="row" @submit.prevent="load()">
  <label>Từ ngày<input type="date" x-model="f.from" required></label>
  <label>Đến ngày<input type="date" x-model="f.to" required></label>
  <label>Mã hoặc tên<input x-model="f.q" maxlength="150"></label>
  <label>Loại<select x-model="kind" @change="shown()"><option value="">Trễ và sớm</option><template x-for="[key, label] in Object.entries(KINDS)" :key="key"><option :value="key" :selected="key === kind" x-text="label"></option></template></select></label>
  <label>Mức<select x-model="level" @change="shown()"><option value="">Bị tính lỗi</option><template x-for="[key, label] in Object.entries(LEVELS)" :key="key"><option :value="key" :selected="key === level" x-text="label"></option></template><option value="all" :selected="level === 'all'">Tất cả</option></select></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
</form>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="!data.has_schedule">Ngày bắt đầu chưa có đợt lịch nào áp dụng, nên chưa tính được.</p>
    <p class="msg warn" x-show="data.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${data.unmarked_fridays.map(dmy).join(', ')}. Chưa kết luận trễ, sớm các ngày này.`"></span> <a x-show="can('calendar.edit')" :href="`?page=lich_truc&month=${(data.unmarked_fridays[0] ?? '').slice(0, 7)}`">Đánh dấu</a></p>
    <p class="msg warn" x-show="unknown() && !['all', 'unknown'].includes(level)"><span x-text="`Còn ${unknown()} lần chưa kết luận, thường vì buổi đó thiếu lượt chấm. Chưa tính vào bảng dưới.`"></span> <button type="button" class="link" @click="level = 'unknown'; shown()" data-icon="xem">Xem các lần này</button></p>
    <p role="group" aria-label="Cách xem">
      <button type="button" :class="{ alt: mode !== 'people' }" :aria-pressed="mode === 'people'" @click="show('people')" data-icon="nguoi">Theo người</button>
      <button type="button" :class="{ alt: mode !== 'each' }" :aria-pressed="mode === 'each'" @click="show('each')" data-icon="ds">Từng lần</button>
    </p>
    <p><strong x-text="summary()"></strong> <span class="muted">So với giờ lịch cố định, không gồm ca trực. Về sớm đến 5 phút có thể được trừ vào làm thêm khi tính công tháng.</span></p>
    <template x-if="mode === 'people'"><div>
      <div class="table"><table>
        <thead><tr><th>Mã</th><th>Tên</th><th>Chức danh</th><th class="num">Số lần<br>đi trễ</th><th class="num">Phút trễ</th><th class="num">Số lần<br>về sớm</th><th class="num">Phút sớm</th><th class="num">Trên<br>5 phút</th><th class="num">Tổng<br>số lần</th></tr></thead>
        <tbody>
          <template x-for="p in cut(people, 'people')" :key="p.employee_id"><tr>
            <td x-text="p.code"></td><td><button type="button" class="link" @click="open(p)" x-text="p.name" data-icon="xem" title="Xem từng lần của người này"></button></td><td x-text="p.group"></td>
            <td class="num" x-text="p.late || ''"></td><td class="num" x-text="p.late_minutes || ''"></td><td class="num" x-text="p.early || ''"></td><td class="num" x-text="p.early_minutes || ''"></td><td class="num" x-text="p.heavy || ''"></td><td class="num"><strong x-text="p.total"></strong></td>
          </tr></template>
          <tr x-show="!people.length"><td colspan="9">Không có ai đi trễ, về sớm theo bộ lọc này.</td></tr>
        </tbody>
      </table></div>
<?php phan_trang('people', 'people') ?>
    </div></template>
    <template x-if="mode === 'each'"><div>
      <p x-show="person"><span x-text="`Đang xem riêng ${person?.name}, mã ${person?.code}.`"></span> <button type="button" class="alt" @click="show('people')" data-icon="lui">Quay lại</button></p>
      <div class="table"><table>
        <thead><tr><th>Ngày</th><th>Mã</th><th>Tên</th><th>Buổi</th><th>Loại</th><th>Giờ lịch</th><th>Giờ chấm</th><th class="num">Số phút</th><th>Mức</th><th x-show="can('punches.view')"></th></tr></thead>
        <tbody>
          <template x-for="x in cut(each, 'each')" :key="x.key"><tr>
            <td x-text="`${weekday(x.date)} ${dmy(x.date)}`"></td><td x-text="x.code"></td><td x-text="x.name"></td><td x-text="SESSIONS[x.session]"></td><td x-text="KINDS[x.kind]"></td>
            <td x-text="x.due"></td><td><span x-text="x.at"></span><div class="muted" x-show="x.edits.length" x-text="`Chỉnh giờ: ${x.edits.join(', ')}`"></div></td><td class="num" x-text="x.minutes"></td>
            <td><span class="tag" :class="{ error: x.level === 'heavy', warn: x.level === 'light' }" x-text="LEVELS[x.level]"></span></td>
            <td x-show="can('punches.view')"><a :href="`?page=luot_cham&from=${x.date}&to=${x.date}&q=${encodeURIComponent(x.code)}`" title="Mở lượt chấm ngày này, chấm bù hoặc chỉnh giờ nếu cần">Lượt chấm</a></td>
          </tr></template>
          <tr x-show="!each.length"><td colspan="10">Không có lần nào theo bộ lọc này.</td></tr>
        </tbody>
      </table></div>
<?php phan_trang('each', 'each') ?>
    </div></template>
  </div>
</template>
