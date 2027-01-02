<div class="view-bar"><p role="group" aria-label="Cách xem">
  <button type="button" :class="{ alt: mode !== 'day' }" :aria-pressed="mode === 'day'" :disabled="busy" @click="show('day')" data-icon="ds">Theo ngày</button>
  <button type="button" :class="{ alt: mode !== 'month' }" :aria-pressed="mode === 'month'" :disabled="busy" @click="show('month')" data-icon="lich">Theo tháng</button>
</p>
<button type="button" class="alt" :disabled="busy || !marks" @click="openMarks()" data-icon="ds" title="Ký hiệu dùng chung cho lịch làm việc và chấm công">Quy tắc ghi</button></div>
<div x-show="mode === 'day'">
<form class="row" @submit.prevent="load()">
  <label>Từ ngày<input type="date" x-model="f.from"></label>
  <label>Đến ngày<input type="date" x-model="f.to"></label>
  <label>Mã hoặc tên<input x-model="f.q" maxlength="150"></label>
  <label>Hiện<select x-model="only" @change="pageNo.day = 1"><option value="">Tất cả</option><option value="1">Chỉ ngày có vấn đề</option></select></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
</form>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="!data.has_schedule">Ngày bắt đầu chưa có đợt lịch nào áp dụng, nên chưa tính được công.</p>
    <p class="msg warn" x-show="data.open_weeks.length"><span x-text="`Chưa chốt lịch tuần bắt đầu ${data.open_weeks.map(dmy).join(', ')}. Đang tạm tính theo lịch cố định.`"></span> <a x-show="can('schedules.view')" :href="pageUrl({ page: 'lich_lam_viec', tab: 'actual', date: data.open_weeks[0] })">Mở lịch tuần</a></p>
    <p class="msg warn" x-show="data.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${data.unmarked_fridays.map(dmy).join(', ')}. Chưa kết luận trễ, sớm các ngày này.`"></span> <a x-show="can('calendar.edit')" :href="pageUrl({ page: 'lich_truc', month: (data.unmarked_fridays[0] ?? '').slice(0, 7) })">Đánh dấu</a></p>
    <p class="msg ok" x-show="data.closed_months.length" x-text="`Tháng ${data.closed_months.map(my).join(', ')} đã chốt, nên hiện số liệu tại lúc chốt.`"></p>
    <details class="msg warn" x-show="data.no_code.length">
      <summary x-text="`${data.no_code.length} người chưa có mã chấm công nên chưa tính được`"></summary>
      <p x-text="data.no_code.join(', ')"></p>
    </details>
    <p class="muted" x-text="`${rows.length} dòng. Giờ công tính theo lịch của buổi đủ lượt chấm, không gồm giờ trực.`"></p>
    <div class="table wide"><table>
      <thead><tr><th>Ngày</th><th>Nhân viên</th><th>Giờ theo lịch</th><th>Lượt chấm</th><th>Trễ, sớm</th><th>Trực, làm thêm</th><th class="num">Giờ công</th><th>Cần xem</th></tr></thead>
      <tbody>
        <template x-for="r in cut(rows, 'day')" :key="`${r.employee_id}-${r.date}`">
          <tr>
            <td x-text="`${weekday(r.date)} ${dmy(r.date)}`"></td><td><div x-text="r.name"></div><div class="muted" x-text="`Mã ${r.code}`"></div></td>
            <td><template x-for="s in parts(r)" :key="s.key"><div><span x-text="`${s.name} ${s.from}–${s.to}`"></span> <span :class="bad(s.status) ? 'error' : 'muted'" x-show="s.label" x-text="s.label"></span><template x-if="s.mark"><span :class="s.mark.color ? ['tag', tint(s.mark.color)] : 'muted'" :style="paint(s.mark.color)" x-text="s.mark.text" :title="s.mark.title"></span></template></div></template></td>
            <td><span class="times" x-text="r.punches.join('  ')"></span><div class="muted" x-show="r.corrections.length" x-text="`Bổ sung: ${r.corrections.join(', ')}`"></div><div class="muted" x-show="r.edits.length" x-text="`Chỉnh giờ: ${r.edits.join(', ')}`"></div></td>
            <td class="wrap"><template x-for="x in faults(r)" :key="x.text"><div :class="x.bad ? 'error' : 'muted'" x-text="x.text"></div></template></td>
            <td class="wrap"><template x-for="m in dayMarks(r)" :key="m.text"><span class="day-mark"><span :class="m.color ? ['tag', tint(m.color)] : 'muted'" :style="paint(m.color)" x-text="m.text" :title="m.title"></span></span></template><span :class="{ error: bad(r.duty?.status) }" x-text="duty(r.duty)"></span><div x-show="r.overtime" x-text="overtime(r.overtime)"></div></td>
            <td class="num" x-text="hours(r.work_minutes)"></td>
            <td class="wrap"><div class="error" x-show="r.review.length" x-text="`Lượt chưa rõ: ${r.review.join(', ')}`"></div><template x-for="n in r.notes" :key="n"><div class="warn" x-text="NOTES[n] ?? n"></div></template></td>
          </tr>
        </template>
        <tr x-show="!rows.length"><td colspan="8">Không có dữ liệu phù hợp.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('rows', 'day') ?>
<?php require __DIR__.'/../app/chu_thich.php' ?>
  </div>
</template>
</div>
<div x-show="mode === 'month'" x-cloak>
<form class="row" @submit.prevent="loadMonth()">
  <label>Tháng<input type="month" x-model="m.month" required></label>
  <label>Mã hoặc tên<input x-model="m.q" maxlength="150"></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
</form>
<template x-if="monthly">
  <div>
    <p class="msg ok" x-show="monthly.closing" x-text="monthly.closing && `Tháng ${my(monthly.month)} đã chốt lần ${monthly.closing.version} lúc ${monthly.closing.at.slice(11)} ${dmy(monthly.closing.at)}, người chốt: ${monthly.closing.by}. Sửa lịch hay đơn sau đó không làm đổi số liệu này.`"></p>
    <p x-show="can('timesheets.view') || can('timesheets.export')">
      <button type="button" class="alt" x-show="can('timesheets.view')" :disabled="busy" @click="openCheck()" x-text="monthly.closing ? 'Lịch sử' : 'Kiểm tra'" :data-icon="monthly.closing ? 'lich_su' : 'chon'" :title="monthly.closing ? 'Lịch sử chốt tháng' : 'Kiểm tra trước khi chốt tháng'"></button>
      <button type="button" class="alt" x-show="can('timesheets.export')" @click="exportExcel()" data-icon="xuat" :title="monthly.closing ? 'Xuất số liệu đã chốt' : 'Số liệu tạm tính, tháng chưa chốt'">Xuất Excel</button>
    </p>
    <template x-if="check">
      <section>
        <h2 x-text="`Chốt tháng ${my(check.month)}`"></h2>
        <template x-if="!check.closed"><div>
          <div class="msg error" x-show="check.blocking.length">Phải xử lý xong mới chốt được:<ul><template x-for="t in check.blocking" :key="t"><li x-text="t"></li></template></ul></div>
          <p class="msg ok" x-show="!check.blocking.length">Không còn gì cản việc chốt tháng.</p>
          <details x-show="check.warnings.length" open>
            <summary x-text="`${check.warnings.length} người cần xem lại. Vẫn chốt được, nhưng số liệu sẽ giữ nguyên như hiện tại.`"></summary>
            <div class="table"><table><tbody><template x-for="(w, i) in cut((check?.warnings ?? []), 'check')" :key="i"><tr><td x-text="w.name"></td><td class="wrap" x-text="w.text"></td></tr></template></tbody></table></div>
<?php phan_trang('(check?.warnings ?? [])', 'check') ?>
          </details>
          <form class="row" x-show="!check.blocking.length && can('timesheets.close')" @submit.prevent="closeMonth()">
            <label>Ghi chú<input x-model="note" maxlength="255"></label>
            <label>Đã xem các mục trên<input type="checkbox" x-model="sure" required></label>
            <button :disabled="busy || !sure" data-icon="khoa">Chốt tháng</button>
          </form>
        </div></template>
        <template x-if="check.closed && can('timesheets.reopen')">
          <form class="row" @submit.prevent="reopen()">
            <label>Lý do mở lại<input x-model="reason" required maxlength="255"></label>
            <button class="alt" :disabled="busy" data-icon="mo" title="Mở lại tháng đã chốt">Mở lại</button>
          </form>
        </template>
        <p class="muted" x-show="check.closed && !can('timesheets.reopen')">Cần sửa thì nhờ người có quyền mở lại tháng.</p>
        <ul x-show="check.history.length"><template x-for="t in check.history" :key="t"><li x-text="t"></li></template></ul>
      </section>
    </template>
    <p class="msg warn" x-show="!monthly.closing">Số liệu còn thay đổi cho đến khi chốt tháng. Chỉ tính đơn đã duyệt đủ cấp; buổi nghỉ chưa có đơn được duyệt vẫn hiện là vắng.</p>
    <p class="msg warn" x-show="monthly.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${monthly.unmarked_fridays.map(dmy).join(', ')}.`"></span> <a x-show="can('calendar.edit')" :href="pageUrl({ page: 'lich_truc', month: monthly.month })">Đánh dấu</a></p>
    <details class="msg warn" x-show="monthly.no_code.length">
      <summary x-text="`${monthly.no_code.length} người chưa có mã chấm công nên chưa tính được`"></summary>
      <p x-text="monthly.no_code.join(', ')"></p>
    </details>
    <p class="muted" x-text="`${monthly.rows.length} người. Đơn vị là giờ; dấu … là chưa kết luận. Bấm vào tên để xem cách tính.`"></p>
    <div class="table wide"><table>
      <thead><tr><th>Mã</th><th>Tên</th><th class="num">Mức chuẩn</th><th class="num">Tổng giờ</th><th class="num">Vượt mức</th><th class="num">Thiếu</th><th class="num">Làm thêm<br>ngoài lịch</th><th class="num">Làm thêm<br>ngày lễ</th><th>Ca trực</th><th class="num">Lỗi nhẹ</th><th class="num">Lỗi nặng</th><th class="num">Điểm trừ<br>gợi ý</th><th>Cần xử lý</th></tr></thead>
      <tbody>
        <template x-for="r in cut(monthly.rows, 'month')" :key="r.employee_id">
          <tr>
            <td x-text="r.code"></td>
            <td><button type="button" class="link" :disabled="busy" @click="open(r)" x-text="r.name" data-icon="xem" title="Xem cách tính"></button></td>
            <td class="num" x-text="h(r.standard)"></td><td class="num" x-text="h(r.total)"></td><td class="num" x-text="h(r.excess)"></td><td class="num" x-text="h(r.shortage_left)"></td>
            <td class="num" x-text="h(r.outside_left)"></td><td class="num" x-text="h(r.holiday_overtime)"></td><td x-text="duties(r)"></td>
            <td class="num" x-text="r.light"></td><td class="num" x-text="r.heavy"></td><td class="num" x-text="r.points ?? '…'"></td>
            <td><div class="muted" x-show="r.open.length" x-text="openText(r)"></div><template x-for="t in todo(r)" :key="t"><div x-text="t"></div></template></td>
          </tr>
        </template>
        <tr x-show="!monthly.rows.length"><td colspan="13">Không có nhân viên phù hợp.</td></tr>
      </tbody>
    </table></div>
<?php phan_trang('monthly.rows', 'month') ?>
    <section x-ref="detail">
      <template x-if="detail">
        <div>
          <h2 x-text="`${detail.employee.name}, tháng ${detail.month.split('-').reverse().join('/')}`"></h2>
          <p class="muted" x-show="detail.result.open.length" x-text="`${openText(detail.result)}, nên chưa kết luận vượt, thiếu và điểm trừ.`"></p>
          <div class="table"><table><tbody>
            <template x-for="[label, value] in steps(detail.result)" :key="label"><tr><td x-text="label"></td><td x-text="value"></td></tr></template>
            <tr x-show="duties(detail.result)"><td>Ca trực, không cộng vào giờ công</td><td x-text="duties(detail.result)"></td></tr>
            <tr x-show="leaves(detail.result)"><td>Buổi nghỉ có đăng ký</td><td x-text="leaves(detail.result)"></td></tr>
          </tbody></table></div>
          <h2>Các lần trễ, về sớm</h2>
          <p class="muted" x-show="!detail.result.faults.length">Không có.</p>
          <ul><template x-for="x in detail.result.faults" :key="`${x.date}-${x.session}-${x.kind}`"><li x-text="`${weekday(x.date)} ${dmy(x.date)}: ${faultText(x)}`"></li></template></ul>
          <h2>Giờ công từng ngày</h2>
          <p><template x-for="d in detail.days" :key="d.date"><span x-text="`${d.date.slice(8)}: ${h(d.work_minutes)}${d.overtime_minutes ? ` (+${d.overtime_minutes} phút làm thêm)` : ''}; `"></span></template></p>
          <p><a :href="pageUrl({ page: 'bang_cong', from: `${detail.month}-01`, to: detail.days.at(-1)?.date ?? detail.month + '-01', q: detail.employee.code })">Xem lượt chấm từng ngày</a></p>
        </div>
      </template>
    </section>
  </div>
</template>
</div>
<?php require __DIR__.'/../app/quy_tac_ghi.php' ?>
