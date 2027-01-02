<div class="view-bar"><div class="views"><p role="group" aria-label="Loại lịch">
  <button type="button" :class="{ alt: tab !== 'actual' }" :aria-pressed="tab === 'actual'" :disabled="busy" @click="show('actual')" data-icon="lich" title="Lịch từng tuần: ai làm, nghỉ, trực ngày nào">Thực tế</button>
  <button type="button" :class="{ alt: tab !== 'fixed' }" :aria-pressed="tab === 'fixed'" :disabled="busy" @click="show('fixed')" data-icon="nguoi" title="Giờ làm lặp lại hằng tuần của từng người, dùng để tính trễ, sớm">Cố định</button>
</p>
<p role="group" aria-label="Xem theo" x-show="tab === 'actual'">
  <button type="button" :class="{ alt: span !== 'week' }" :aria-pressed="span === 'week'" :disabled="busy || !sheet" @click="see('week')" data-icon="ds" title="Xem và sửa lịch từng tuần">Lịch tuần</button>
  <button type="button" :class="{ alt: span !== 'month' }" :aria-pressed="span === 'month'" :disabled="busy || !sheet" @click="see('month')" data-icon="lich" title="Xem lịch cả tháng">Lịch tháng</button>
</p></div>
<div class="views"><button type="button" class="alt" x-show="tab === 'actual'" :disabled="busy || !sheet || !shown.length" @click="print()" data-icon="in" title="In lịch của những người đang lọc, khổ A4 ngang">In</button>
<button type="button" class="alt" x-show="tab === 'actual'" :disabled="busy || !sheet || !shown.length" @click="download()" data-icon="xuat" title="Tải lịch của những người đang lọc ra Excel">Xuất Excel</button>
<button type="button" class="alt" :disabled="busy || !marks" @click="openMarks()" data-icon="ds" title="Ký hiệu dùng chung cho lịch làm việc và chấm công">Quy tắc ghi</button></div></div>
<template x-if="tab === 'actual' && span === 'month' && month">
  <div>
    <p class="msg warn" x-show="month.open_weeks.length" x-text="`Chưa chốt tuần bắt đầu ${month.open_weeks.map((d) => dmy(d).slice(0, 5)).join(', ')}. Các tuần này đang tạm theo lịch cố định.`"></p>
    <div class="panel nopick schedule weekly">
      <div class="bar">
        <button type="button" class="alt" :disabled="busy" @click="openMonth(month.previous)" data-icon="truoc" title="Tháng trước">Trước</button>
        <input type="month" required :value="month.month" :disabled="busy" @change="$el.value && openMonth($el.value)" aria-label="Xem tháng">
        <button type="button" class="alt" :disabled="busy" @click="openMonth(month.next)" data-icon="sau" title="Tháng sau">Sau</button>
        <span class="end">
          <input type="search" x-model="q" maxlength="150" placeholder="Tìm tên, chức danh" aria-label="Tìm tên, chức danh">
          <select x-model="department" aria-label="Khoa phòng"><option value="">Mọi khoa phòng</option><template x-for="d in departments" :key="d"><option :value="d" :selected="d === department" x-text="d"></option></template></select>
        </span>
      </div>
      <div class="table wide"><table class="week monthly">
        <thead><tr><th>Tên</th><template x-for="d in month.days" :key="d.date"><th :class="{ holiday: d.is_holiday || d.weekday === 7, monday: d.weekday === 1 }"><button type="button" :disabled="busy" @click="openDay(d.date)" :title="`Mở tuần có ngày ${dmy(d.date)}${d.is_holiday ? ', ngày lễ' : ''}`"><small x-text="WEEKDAYS[d.weekday]"></small><span x-text="+d.date.slice(8)"></span></button></th></template><th class="num">Giờ</th></tr></thead>
        <tbody>
          <template x-for="e in cut(shown, 'week')" :key="e.id">
            <tr>
              <td><b x-text="e.name"></b><small x-text="e.group"></small></td>
              <template x-for="d in month.days" :key="d.date"><td :class="{ monday: d.weekday === 1, free: d.weekday === 7 || d.is_holiday }"><template x-for="(line, i) in e.days[d.date]?.parts ?? []" :key="i"><div><template x-for="p in line" :key="p.text"><span :class="colorOf(p.key) && ['tag', tint(colorOf(p.key))]" :style="paint(colorOf(p.key))" x-text="p.text" :title="nameOf(p)"></span></template></div></template></td></template>
              <td class="num" x-text="e.hours"></td>
            </tr>
          </template>
          <tr x-show="!shown.length"><td :colspan="month.days.length + 2">Không có nhân viên nào.</td></tr>
        </tbody>
      </table></div>
<?php phan_trang('shown', 'week') ?>
    </div>
    <p class="muted">X là làm cả ngày, LĐ là trực lãnh đạo. Lịch tháng chỉ để xem; bấm vào một ngày để mở tuần đó và sửa.</p>
<?php $withWork = true;
require __DIR__.'/../app/chu_thich.php' ?>
  </div>
</template>
<template x-if="tab === 'actual' && span === 'week' && week">
  <div>
    <p class="msg warn" x-show="week.remind && week.remind !== week.week"><span x-text="`Chưa chốt lịch tuần sau, bắt đầu ${dmy(week.remind)}.`"></span> <button type="button" class="link" :disabled="busy" @click="openWeek(week.remind)" data-icon="lich">Mở tuần sau</button></p>
    <div class="panel nopick schedule weekly">
      <div class="bar">
        <button type="button" class="alt" :disabled="busy" @click="openWeek(week.previous)" data-icon="truoc" title="Tuần trước">Trước</button>
        <input type="date" data-week required :value="week.week" :disabled="busy" @change="$el.value && openWeek($el.value)" aria-label="Xem tuần có ngày">
        <button type="button" class="alt" :disabled="busy" @click="openWeek(week.next)" data-icon="sau" title="Tuần sau">Sau</button>
        <b x-text="`${dmy(week.week)} – ${dmy(week.days[6].date)}`"></b>
        <span class="tag" :class="week.finalized ? 'ok' : 'warn'" x-text="week.finalized ? 'Đã chốt' : 'Chưa chốt'" :title="week.finalized ? `${week.finalized.by} chốt lúc ${hms(week.finalized.at)} ${dmy(week.finalized.at)}` : 'Bảng công đang tạm tính theo lịch cố định'"></span>
        <span class="end">
          <input type="search" x-model="q" maxlength="150" placeholder="Tìm tên, chức danh" aria-label="Tìm tên, chức danh">
          <select x-model="department" aria-label="Khoa phòng"><option value="">Mọi khoa phòng</option><template x-for="d in departments" :key="d"><option :value="d" :selected="d === department" x-text="d"></option></template></select>
          <button type="button" x-show="!week.finalized && can('schedules.edit') && (!week.started || can('schedules.override'))" :disabled="busy" @click="finalize()" data-icon="khoa" title="Chốt lịch tuần này để tính công">Chốt tuần</button>
        </span>
      </div>
      <div class="table wide"><table class="week">
        <thead><tr><th>Tên</th><template x-for="d in week.days" :key="d.date"><th><span x-text="`${WEEKDAYS[d.weekday]} ${dmy(d.date).slice(0, 5)}`"></span><small x-text="d.note"></small></th></template><th class="num">Giờ</th></tr></thead>
        <tbody>
          <template x-for="e in cut(shown, 'week')" :key="e.id">
            <tr>
              <td><b x-text="e.name"></b><small x-text="e.group"></small></td>
              <template x-for="c in e.cells" :key="c.date"><td><button type="button" class="slot" :class="c.look" :disabled="!c.working || !can(week.locked ? 'schedules.override' : 'schedules.edit')" @click="edit(e, c)" :title="c.title"><span class="codes"><template x-for="p in c.parts" :key="p.text"><span :class="p.color ? ['tag', tint(p.color)] : ''" :style="paint(p.color)" x-text="p.text"></span></template></span><small class="codes" x-show="c.subs.length"><template x-for="p in c.subs" :key="p.text"><span :class="p.color ? ['tag', tint(p.color)] : ''" :style="paint(p.color)" x-text="p.text"></span></template></small></button></td></template>
              <td class="num" x-text="e.hours"></td>
            </tr>
          </template>
          <tr x-show="!shown.length"><td colspan="9">Không có nhân viên nào.</td></tr>
        </tbody>
      </table></div>
<?php phan_trang('shown', 'week') ?>
    </div>
<?php $withWork = true;
require __DIR__.'/../app/chu_thich.php' ?>
    <p class="muted">Nghỉ bù ngày lễ chỉ xếp trong tháng của ngày lễ. Giờ lấy từ lịch cố định, trỏ vào ô để xem. Ca trực sửa ở <a href="<?= pageUrl(['page' => 'lich_truc']) ?>" x-show="can('calendar.view')">Lịch trực</a><span x-show="!can('calendar.view')">Lịch trực</span>; nghỉ phép chọn ngay trên ô hoặc làm đơn.</p>
    <template x-if="week.changes.length">
      <div>
        <h2>Đã sửa sau khi khóa tuần</h2>
        <div class="table"><table>
          <thead><tr><th>Lúc</th><th>Người sửa</th><th>Nhân viên</th><th>Ngày</th><th>Trước</th><th>Sau</th><th>Lý do</th></tr></thead>
          <tbody><template x-for="c in cut(week.changes, 'changes')" :key="c.id"><tr><td x-text="`${hms(c.created_at).slice(0, 5)} ${dmy(c.created_at)}`"></td><td x-text="c.user"></td><td x-text="c.employee"></td><td x-text="dmy(c.date)"></td><td x-text="c.before"></td><td x-text="c.after"></td><td x-text="c.reason"></td></tr></template></tbody>
        </table></div>
<?php phan_trang('week.changes', 'changes') ?>
      </div>
    </template>
    <dialog class="modal small" x-ref="day" aria-labelledby="day-title">
      <form @submit.prevent="saveDay()">
        <header><h2 id="day-title" x-text="pick.name"></h2><span class="muted" x-text="pick.label"></span></header>
        <div class="body">
          <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
          <p class="day-duty"><b>Ca trực</b><template x-if="pick.duty && pick.duty !== 'leader'"><span class="tag" :class="tint(markOf(pick.duty === 'ward' ? 'ward' : 'duty').color)" :style="paint(markOf(pick.duty === 'ward' ? 'ward' : 'duty').color)" x-text="markOf(pick.duty === 'ward' ? 'ward' : 'duty').text"></span></template><span x-text="[pick.duty ? week.roles[pick.duty] : 'Không trực', pick.afterDuty && 'hôm nay ra trực'].filter(Boolean).join(', ')"></span><small class="muted">Lấy từ Lịch trực</small></p>
          <h3>Làm việc</h3>
          <p class="choices">
            <template x-for="o in options" :key="o.key"><label><input type="radio" name="mark" :value="o.key" x-model="pick.mark"><span><b :class="o.color && ['tag', tint(o.color)]" :style="paint(o.color)" x-text="o.text"></b><small x-text="o.hint"></small></span></label></template>
          </p>
          <template x-if="rests.length"><div>
            <h3>Nghỉ</h3>
            <p class="muted" x-show="restBlocked" x-text="restBlocked"></p>
            <p class="choices">
              <template x-for="m in rests" :key="m.key"><label :class="{ off: restBlocked }"><input type="radio" name="mark" :value="`leave:${m.key}`" x-model="pick.mark" :disabled="restBlocked"><span><b class="tag" :class="tint(m.color)" :style="paint(m.color)" x-text="m.code"></b><small x-text="m.name"></small></span></label></template>
            </p>
            <div class="tools rest-span" x-show="rest && pick.sessions === 2">
              <template x-for="[key, label] in [['all', 'Cả ngày'], ['am', 'Buổi sáng'], ['pm', 'Buổi chiều']]" :key="key"><label class="check"><input type="radio" name="span" :value="key" x-model="pick.span"> <span x-text="`${label} (${markOf(rest, key !== 'all').text})`"></span></label></template>
              <label x-show="pick.span !== 'all'"><span x-text="pick.span === 'am' ? 'Buổi chiều' : 'Buổi sáng'"></span><select x-model="pick.other"><option value="">Không nghỉ</option><template x-for="m in rests" :key="m.key"><option :value="m.key" :selected="m.key === pick.other" x-text="`${m.code}/2 ${m.name}`"></option></template></select></label>
            </div>
            <p class="muted" x-show="rest">Lưu là ghi nhận nghỉ ngay, web tự tạo đơn đã duyệt ở trang Đơn từ. Đổi sang ký hiệu khác thì đơn đó bị hủy.</p>
          </div></template>
          <template x-if="pick.mark === 'custom'"><div>
<?php foreach (['am' => 'Sáng', 'pm' => 'Chiều'] as $session => $label) { ?>
            <p class="tools"><b class="session"><?= $label ?></b><input type="time" x-model="pick.s.<?= $session ?>.from" aria-label="<?= $label ?>, từ"> – <input type="time" x-model="pick.s.<?= $session ?>.to" aria-label="<?= $label ?>, đến"></p>
<?php } ?>
          </div></template>
          <label x-show="week.locked">Lý do sửa<input x-model="pick.reason" maxlength="255" :required="week.locked"></label>
          <p class="muted" x-show="week.locked">Tuần này đã chốt hoặc đã bắt đầu, nên lần sửa này được lưu lại cùng lý do.</p>
        </div>
        <footer>
          <button type="button" class="alt" @click="$refs.day.close()" data-icon="dong">Hủy</button>
          <button :disabled="busy" data-icon="luu">Lưu</button>
        </footer>
      </form>
    </dialog>
  </div>
</template>
<?php // Bản in: đủ mọi người đang lọc, không theo trang; chỉ có lúc bấm In.?>
<template x-if="paper">
  <section class="paper" :class="span">
    <h2 x-text="paperTitle()"></h2>
    <p x-show="department" x-text="department"></p>
    <p x-show="paperNote()" x-text="paperNote()"></p>
    <table>
      <thead><tr><th>TT</th><th>Họ và tên</th><th>Chức danh</th><template x-for="d in sheet.days" :key="d.date"><th :class="{ holiday: d.is_holiday || d.weekday === 7 }"><div x-text="WEEKDAYS[d.weekday]"></div><div x-text="span === 'month' ? +d.date.slice(8) : dmy(d.date).slice(0, 5)"></div></th></template><th>Giờ</th></tr></thead>
      <tbody><template x-for="(e, i) in shown" :key="e.id"><tr><td x-text="i + 1"></td><td x-text="e.name"></td><td x-text="e.group"></td><template x-for="d in sheet.days" :key="d.date"><td x-text="paperCell(e.days[d.date])"></td></template><td x-text="e.hours"></td></tr></template></tbody>
    </table>
    <p class="key" x-text="paperKey()"></p>
  </section>
</template>
<template x-if="tab === 'fixed' && data">
  <div>
    <template x-if="period">
      <div>
        <p class="muted" x-text="`Lịch gốc của từng người, áp dụng từ ${dmy(period.starts_on)} đến khi có đợt sau. Tổng giờ tuần chưa trừ buổi nghỉ và không gồm thứ Sáu không mổ.`"></p>
        <div class="panel nopick schedule">
        <form class="bar" @submit.prevent="run(() => load())">
          <b>Đợt lịch</b>
          <select class="period" x-model="periodId" aria-label="Đợt lịch"><template x-for="p in data.periods" :key="p.id"><option :value="p.id" :selected="p.id == periodId" x-text="`${dmy(p.starts_on)}: ${p.name}`"></option></template></select>
          <button data-icon="tim">Xem</button>
          <span class="end" x-show="can('schedules.edit')">
            <button type="button" class="alt" :disabled="busy" @click="template()" data-icon="mau" title="Tải file Excel có sẵn nhân viên và lịch của đợt này để sửa">File mẫu</button>
            <button type="button" :disabled="busy" @click="openImport()" data-icon="nap" title="Nhập lịch cố định từ file Excel vào đợt này">Nhập Excel</button>
          </span>
        </form>
        <div class="table wide"><table>
          <thead><tr><th>Tên</th><th>Chức danh</th><template x-for="r in data.rows" :key="r.key"><th x-text="r.label"></th></template><th class="num">Giờ/tuần</th></tr></thead>
          <tbody>
            <template x-for="e in cut(data.employees, 'list')" :key="e.id">
              <tr>
                <td><a :href="pageUrl({ page: 'lich_nhan_vien', period: data.period_id, id: e.id })" x-text="e.name"></a></td><td x-text="e.group"></td>
                <template x-for="r in data.rows" :key="r.key"><td><div x-text="e.slots[r.key + '-am'] ?? '-'"></div><div x-text="e.slots[r.key + '-pm'] ?? '-'"></div></td></template>
                <td class="num" x-text="e.hours"></td>
              </tr>
            </template>
          </tbody>
        </table></div>
<?php phan_trang('data.employees', 'list') ?>
        </div>
      </div>
    </template>
    <p x-show="!period">Chưa có đợt lịch nào.</p>
    <dialog class="modal" x-ref="import" aria-labelledby="import-title">
      <template x-if="file">
      <form @submit.prevent="saveImport()">
        <header><h2 id="import-title">Nhập lịch cố định từ Excel</h2><span class="muted" x-text="`Vào đợt ${period?.name ?? ''}. Xem lại rồi bấm Lưu mới ghi`"></span></header>
        <div class="body">
          <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
          <div class="pick"><label>File Excel .xlsx<input type="file" accept=".xlsx" :disabled="busy" @change="readFile($event.target)"></label>
          <button type="button" class="alt" @click="template()" data-icon="mau" title="Tải file Excel có sẵn nhân viên và lịch của đợt này">File mẫu</button></div>
          <p class="muted" x-show="!file.rows">Không cần đúng file mẫu, chỉ cần đúng tên cột: Mã chấm công hoặc Họ và tên, và các buổi như T2 sáng, T2 chiều, CN sáng, T6 không mổ sáng. Giờ ghi dạng 07:00-11:00. Ô để trống là không làm; cột và người không có trong file thì giữ nguyên.</p>
          <template x-if="file.rows"><div>
            <p class="msg" :class="problems().length ? 'warn' : 'ok'" x-text="summary()"></p>
            <p class="muted" x-text="`Cột buổi đọc được: ${file.columns.map(slotName).join(', ')}.`"></p>
            <label class="check"><input type="checkbox" x-model="file.only"> Chỉ hiện dòng có thay đổi hoặc cần xem lại</label>
            <div class="table"><table class="plan import">
              <thead><tr><th>Lưu</th><th>Dòng</th><th>Nhân viên</th><th>Thay đổi</th></tr></thead>
              <tbody><template x-for="r in file.rows.filter((r) => !file.only || r.note || r.errors.length || changes(r).length)" :key="r.line"><tr>
                <td><input type="checkbox" x-model="r.on" :disabled="!savable(r)" :aria-label="`Lưu dòng ${r.line}`"></td>
                <td x-text="r.line"></td>
                <td>
                  <span x-show="!r.note" x-text="[r.code, personOf(r)?.name].filter(Boolean).join(' ')"></span>
                  <template x-if="r.note"><label><span class="warn" x-text="`${[r.code, r.name].filter(Boolean).join(' ')}: ${r.note}`"></span><select x-model="r.employee_id" @change="r.on = savable(r) && !clears(r)" :aria-label="`Nhân viên của dòng ${r.line}`"><option value="">Bỏ qua dòng này</option><template x-for="e in data.employees" :key="e.id"><option :value="e.id" :selected="e.id == r.employee_id" x-text="e.name"></option></template></select></label></template>
                </td>
                <td class="wrap">
                  <template x-for="e in r.errors"><div class="error" x-text="e"></div></template>
                  <div class="warn" x-show="savable(r) && clears(r)">Dòng này để trống mọi buổi, lưu là bỏ các buổi đó. Đánh dấu nếu đúng ý.</div>
                  <template x-for="c in changes(r)" :key="c.key"><div><b x-text="slotName(c.key)"></b> <span class="muted" x-text="c.before || 'không làm'"></span> → <span x-text="c.after || 'không làm'"></span></div></template>
                  <span class="muted" x-show="r.employee_id && !r.errors.length && !changes(r).length">Giống lịch đang có</span>
                </td>
              </tr></template></tbody>
            </table></div>
          </div></template>
        </div>
        <footer><button type="button" class="alt" @click="$refs.import.close()" data-icon="dong">Đóng</button><button x-show="file.rows" :disabled="busy || !chosen().length" data-icon="luu" x-text="`Lưu ${chosen().length} người`"></button></footer>
      </form>
      </template>
    </dialog>
    <h2 x-show="can('schedules.edit')">Thêm đợt lịch</h2>
    <form class="row" x-show="can('schedules.edit')" @submit.prevent="add()">
      <label>Tên đợt<input x-model="form.name" required maxlength="150"></label>
      <label>Áp dụng từ<input type="date" x-model="form.starts_on" required></label>
      <label>Chép lịch từ<select x-model="form.copy_from"><option value="">Để trống</option><template x-for="p in data.periods" :key="p.id"><option :value="p.id" :selected="p.id == form.copy_from" x-text="p.name"></option></template></select></label>
      <button :disabled="busy" data-icon="them">Thêm</button>
    </form>
  </div>
</template>
<?php require __DIR__.'/../app/quy_tac_ghi.php' ?>
