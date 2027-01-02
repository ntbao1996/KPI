<p role="group" aria-label="Khoảng ngày"><template x-for="[key, range] in Object.entries(RANGES)" :key="key"><button type="button" :class="{ alt: !picked(key) }" :aria-pressed="picked(key)" :disabled="busy" @click="pick(key)" data-icon="lich" x-text="range[0]"></button></template></p>
<form class="row" @submit.prevent="load()">
  <label>Từ ngày<input type="date" x-model="f.from" required></label>
  <label>Đến ngày<input type="date" x-model="f.to" required></label>
  <label>Mã hoặc tên<input x-model="f.q" maxlength="150"></label>
  <label>Loại<select x-model="kind" @change="shown()"><option value="">Trễ và sớm</option><template x-for="[key, label] in Object.entries(KINDS)" :key="key"><option :value="key" :selected="key === kind" x-text="label"></option></template></select></label>
  <label>Mức<select x-model="level" @change="shown()"><option value="">Bị tính lỗi</option><template x-for="label in labels()" :key="label"><option :selected="label === level" :value="label" x-text="label"></option></template><option value="all" :selected="level === 'all'">Tất cả</option></select></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
  <button type="button" class="alt" x-show="can('timesheets.rules')" :disabled="busy || !rules" @click="openRule('late')" data-icon="sua" title="Cài các mức đi trễ: tên, số phút, màu">Quy tắc trễ</button>
  <button type="button" class="alt" x-show="can('timesheets.rules')" :disabled="busy || !rules" @click="openRule('early')" data-icon="sua" title="Cài các mức về sớm: tên, số phút, màu">Quy tắc sớm</button>
</form>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="!data.has_schedule">Ngày bắt đầu chưa có đợt lịch nào áp dụng, nên chưa tính được.</p>
    <p class="msg warn" x-show="data.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${data.unmarked_fridays.map(dmy).join(', ')}. Chưa kết luận trễ, sớm các ngày này.`"></span> <a x-show="can('calendar.edit')" :href="pageUrl({ page: 'lich_truc', month: (data.unmarked_fridays[0] ?? '').slice(0, 7) })">Đánh dấu</a></p>
    <p class="msg warn" x-show="unknown() && !['all', 'Chưa kết luận'].includes(level)"><span x-text="`Còn ${unknown()} lần chưa kết luận, thường vì buổi đó thiếu lượt chấm. Chưa tính vào bảng dưới.`"></span> <button type="button" class="link" @click="level = 'Chưa kết luận'; shown()" data-icon="xem">Xem các lần này</button></p>
    <p role="group" aria-label="Cách xem">
      <button type="button" :class="{ alt: mode !== 'people' }" :aria-pressed="mode === 'people'" @click="show('people')" data-icon="nguoi">Theo người</button>
      <button type="button" :class="{ alt: mode !== 'each' }" :aria-pressed="mode === 'each'" @click="show('each')" data-icon="ds">Từng lần</button>
    </p>
    <p><strong x-text="summary()"></strong> <span class="muted">So với giờ lịch cố định, không gồm ca trực.</span> <span class="muted">Về sớm nhẹ có thể được trừ vào làm thêm khi tính công tháng.</span></p>
    <template x-for="[kind, label] in Object.entries(KINDS)" :key="kind"><p class="levels"><span class="muted" x-text="`Mức ${label.toLowerCase()} hiện nay:`"></span> <template x-for="l in rules[kind].today" :key="l.name"><span class="tag" :class="tint(l.color)" :style="paint(l.color)" x-text="`${l.name}: ${span(l)}`"></span></template></p></template>
    <template x-if="mode === 'people'"><div>
      <div class="table"><table>
        <thead><tr><th>Mã</th><th>Tên</th><th>Chức danh</th><th class="num">Số lần<br>đi trễ</th><th class="num">Phút trễ</th><th class="num">Số lần<br>về sớm</th><th class="num">Phút sớm</th><th class="num">Tổng<br>số lần</th><th>Theo mức</th></tr></thead>
        <tbody>
          <template x-for="p in cut(people, 'people')" :key="p.employee_id"><tr>
            <td x-text="p.code"></td><td><button type="button" class="link" @click="open(p)" x-text="p.name" data-icon="xem" title="Xem từng lần của người này"></button></td><td x-text="p.group"></td>
            <td class="num" x-text="p.late || ''"></td><td class="num" x-text="p.late_minutes || ''"></td><td class="num" x-text="p.early || ''"></td><td class="num" x-text="p.early_minutes || ''"></td><td class="num"><strong x-text="p.total"></strong></td><td class="wrap levels"><template x-for="[key, l] in Object.entries(p.labels)" :key="key"><span class="tag" :class="tint(l.color)" :style="paint(l.color)" x-text="`${l.name}: ${l.n}`"></span></template></td>
          </tr></template>
          <tr x-show="!people.length"><td colspan="9">Không có ai đi trễ, về sớm theo bộ lọc này.</td></tr>
        </tbody>
      </table></div>
<?php phan_trang('people', 'people') ?>
    </div></template>
    <template x-if="mode === 'each'"><div>
      <p x-show="person"><span x-text="`Đang xem riêng ${person?.name}, mã ${person?.code}.`"></span> <button type="button" class="alt" @click="show('people')" data-icon="lui">Quay lại</button></p>
      <div class="table"><table>
        <thead><tr><th>Ngày</th><th>Mã</th><th>Tên</th><th>Buổi</th><th>Loại</th><th>Giờ lịch</th><th>Giờ chấm</th><th class="num">Số phút</th><th>Mức</th><th>Phản hồi</th><th></th></tr></thead>
        <tbody>
          <template x-for="x in cut(each, 'each')" :key="x.key"><tr>
            <td x-text="`${weekday(x.date)} ${dmy(x.date)}`"></td><td x-text="x.code"></td><td x-text="x.name"></td><td x-text="SESSIONS[x.session]"></td><td x-text="KINDS[x.kind]"></td>
            <td x-text="x.due"></td><td><span x-text="x.at"></span><div class="muted" x-show="x.edits.length" x-text="`Chỉnh giờ: ${x.edits.join(', ')}`"></div></td><td class="num" x-text="x.minutes"></td>
            <td><span class="tag" :class="tint(x.color)" :style="paint(x.color)" x-text="x.label"></span></td>
            <td class="wrap"><span x-show="x.reason" x-text="x.reason"></span><div class="muted" x-show="x.reason && !x.decision">Chờ xử lý</div><template x-if="x.decision"><div class="muted" x-text="`${x.decision === 'waived' ? 'Không ghi nhận' : 'Vẫn ghi nhận'}: ${x.note}. ${signed(x.decided_by, x.decided_at)}`"></div></template></td>
            <td><button type="button" class="alt" x-show="x.decidable && !x.decision && counted(x)" :disabled="busy" @click="openBox(x, 'decide')" data-icon="duyet" x-text="x.reason ? 'Xử lý' : 'Không ghi nhận'" title="Không tính lỗi lần này, phải ghi lý do"></button>
              <button type="button" class="alt" x-show="x.decidable && x.decision" :disabled="busy" @click="undo(x)" data-icon="lui" title="Hủy kết quả xử lý">Hủy</button>
              <a x-show="can('punches.view')" :href="pageUrl({ page: 'luot_cham', from: x.date, to: x.date, q: x.code })" title="Mở lượt chấm ngày này, chấm bù hoặc chỉnh giờ nếu cần">Lượt chấm</a></td>
          </tr></template>
          <tr x-show="!each.length"><td colspan="11">Không có lần nào theo bộ lọc này.</td></tr>
        </tbody>
      </table></div>
<?php phan_trang('each', 'each') ?>
    </div></template>
  </div>
</template>
<dialog class="modal" x-ref="rule" aria-labelledby="rule-title">
  <template x-if="form">
  <form @submit.prevent="saveRule()">
    <header><h2 id="rule-title" x-text="`Quy tắc ${KINDS[ruleKind].toLowerCase()}`"></h2><span class="muted" x-text="ruleKind === 'late' ? 'Số phút vào sau giờ bắt đầu trong lịch của từng người' : 'Số phút ra trước giờ kết thúc trong lịch của từng người'"></span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <div class="table"><table class="plan rules">
        <thead><tr><th>Tên mức</th><th>Từ phút</th><th>Đến phút</th><th>Màu</th><th>Tính điểm trừ như</th><th>Xem trước</th><th></th></tr></thead>
        <tbody><template x-for="(l, i) in form.levels" :key="l.key"><tr>
          <td><input x-model="l.name" required maxlength="30" :aria-label="`Tên mức ${i + 1}`" :placeholder="`Ví dụ: ${KINDS[ruleKind]}`"></td>
          <td><input type="number" min="1" max="1440" required :readonly="i > 0" :value="start(i)" @input="l.from = $el.value" :aria-label="`Từ phút của mức ${i + 1}`" :title="i > 0 ? 'Tự nối tiếp mức trên' : ''"></td>
          <td><input type="number" :min="start(i)" max="1440" x-model="l.to" :required="i < form.levels.length - 1" :disabled="i === form.levels.length - 1" :placeholder="i === form.levels.length - 1 ? 'trở lên' : ''" :aria-label="`Đến phút của mức ${i + 1}`"></td>
          <td><div class="swatches" role="radiogroup" :aria-label="`Màu của mức ${i + 1}`"><template x-for="[key, label] in Object.entries(rule.colors)" :key="key"><input type="radio" class="tag" :class="tint(key)" :name="`color-${l.key}`" x-effect="$el.checked = key === l.color" @change="l.color = key" :aria-label="label" :title="label"></template><input type="color" :class="{ on: l.color[0] === '#' }" :value="l.color[0] === '#' ? l.color : '#1d70b8'" @input="l.color = $el.value" :aria-label="`Màu khác cho mức ${i + 1}`" title="Chọn màu khác"></div></td>
          <td><select x-model="l.count" :aria-label="`Tính điểm của mức ${i + 1}`"><template x-for="[key, label] in Object.entries(rule.counts)" :key="key"><option :value="key" :selected="key === l.count" x-text="label"></option></template></select></td>
          <td><span class="tag" :class="tint(l.color)" :style="paint(l.color)" x-text="l.name || 'Tên mức'"></span></td>
          <td><button type="button" class="alt" x-show="form.levels.length > 1" @click="removeLevel(i)" data-icon="xoa" :title="`Bỏ mức ${i + 1}`">Bỏ</button></td>
        </tr></template></tbody>
      </table></div>
      <p><button type="button" class="alt" x-show="form.levels.length < 10" @click="addLevel()" data-icon="them">Thêm mức</button></p>
      <label>Áp dụng từ ngày<input type="date" x-model="form.from" required></label>
      <p class="muted">Ít phút hơn mức đầu thì bỏ qua. Mức cuối tính từ số phút đó trở lên. Ngày trước ngày áp dụng vẫn theo mức cũ, tháng đã chốt không đổi.</p>
      <p class="muted" x-show="ruleKind === 'early'">Khi tính công tháng, lần về sớm bị bỏ qua, không tính điểm hoặc tính như lỗi nhẹ được trừ vào giờ làm thêm trước. Đã trừ thì không tính lỗi. Mức tính như lỗi nặng không được trừ.</p>
      <template x-if="rule.history.length"><div>
        <h3>Các lần đã đổi</h3>
        <div class="table"><table>
          <thead><tr><th>Áp dụng từ</th><th>Các mức</th><th>Người đổi</th></tr></thead>
          <tbody><template x-for="(h, i) in rule.history" :key="i"><tr><td x-text="dmy(h.from)"></td><td class="wrap levels"><template x-for="l in h.levels" :key="l.name"><span class="tag" :class="tint(l.color)" :style="paint(l.color)" x-text="`${l.name}: ${span(l)}`"></span></template></td><td x-text="`${h.by}, ${h.at.slice(11)} ${dmy(h.at)}`"></td></tr></template></tbody>
        </table></div>
      </div></template>
    </div>
    <footer><button type="button" class="alt" @click="$refs.rule.close()" data-icon="dong">Đóng</button><button :disabled="busy" data-icon="luu">Lưu</button></footer>
  </form>
  </template>
</dialog>
<?php require __DIR__.'/../app/hop_tre_som.php' ?>
