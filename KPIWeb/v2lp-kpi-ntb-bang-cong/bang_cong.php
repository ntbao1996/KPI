<p role="group" aria-label="Cách xem">
  <button type="button" :class="{ alt: mode !== 'day' }" :aria-pressed="mode === 'day'" :disabled="busy" @click="show('day')">Theo ngày</button>
  <button type="button" :class="{ alt: mode !== 'month' }" :aria-pressed="mode === 'month'" :disabled="busy" @click="show('month')">Theo tháng</button>
</p>
<div x-show="mode === 'day'">
<form class="row" @submit.prevent="load()">
  <label>Từ ngày<input type="date" x-model="f.from"></label>
  <label>Đến ngày<input type="date" x-model="f.to"></label>
  <label>Mã hoặc tên<input x-model="f.q" maxlength="150"></label>
  <label>Hiện<select x-model="only"><option value="">Tất cả</option><option value="1">Chỉ ngày có vấn đề</option></select></label>
  <button :disabled="busy">Xem</button>
</form>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="!data.has_schedule">Ngày bắt đầu chưa có đợt lịch nào áp dụng, nên chưa tính được công.</p>
    <p class="msg warn" x-show="data.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${data.unmarked_fridays.map(dmy).join(', ')}. Chưa kết luận trễ, sớm các ngày này.`"></span> <a x-show="can('hr')" :href="`?page=lich_truc&month=${(data.unmarked_fridays[0] ?? '').slice(0, 7)}`">Đánh dấu</a></p>
    <details class="msg warn" x-show="data.no_code.length">
      <summary x-text="`${data.no_code.length} người chưa có mã chấm công nên chưa tính được`"></summary>
      <p x-text="data.no_code.join(', ')"></p>
    </details>
    <p class="muted" x-text="`${rows.length} dòng. Giờ công tính theo lịch của buổi đủ lượt chấm, không gồm giờ trực.`"></p>
    <div class="table wide"><table>
      <thead><tr><th>Ngày</th><th>Nhân viên</th><th>Giờ theo lịch</th><th>Lượt chấm</th><th>Trễ, sớm</th><th>Trực, làm thêm</th><th class="num">Giờ công</th><th>Cần xem</th></tr></thead>
      <tbody>
        <template x-for="r in rows" :key="`${r.employee_id}-${r.date}`">
          <tr>
            <td x-text="`${weekday(r.date)} ${dmy(r.date)}`"></td><td><div x-text="r.name"></div><div class="muted" x-text="`Mã ${r.code}`"></div></td>
            <td><template x-for="s in parts(r)" :key="s.key"><div><span x-text="`${s.name} ${s.from}–${s.to}`"></span> <span :class="bad(s.status) ? 'error' : 'muted'" x-show="s.label" x-text="s.label"></span></div></template></td>
            <td><span class="times" x-text="r.punches.join('  ')"></span><div class="muted" x-show="r.corrections.length" x-text="`Bổ sung: ${r.corrections.join(', ')}`"></div></td>
            <td class="wrap"><template x-for="x in faults(r)" :key="x.text"><div :class="x.bad ? 'error' : 'muted'" x-text="x.text"></div></template></td>
            <td class="wrap"><span :class="{ error: bad(r.duty?.status) }" x-text="duty(r.duty)"></span><div x-show="r.overtime" x-text="overtime(r.overtime)"></div></td>
            <td class="num" x-text="hours(r.work_minutes)"></td>
            <td class="wrap"><div class="error" x-show="r.review.length" x-text="`Lượt chưa rõ: ${r.review.join(', ')}`"></div><template x-for="n in r.notes" :key="n"><div class="warn" x-text="NOTES[n] ?? n"></div></template></td>
          </tr>
        </template>
        <tr x-show="!rows.length"><td colspan="8">Không có dữ liệu phù hợp.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
</div>
<div x-show="mode === 'month'" x-cloak>
<form class="row" @submit.prevent="loadMonth()">
  <label>Tháng<input type="month" x-model="m.month" required></label>
  <label>Mã hoặc tên<input x-model="m.q" maxlength="150"></label>
  <button :disabled="busy">Xem</button>
</form>
<template x-if="monthly">
  <div>
    <p class="msg warn">Số liệu còn thay đổi cho đến khi chốt tháng. Chỉ tính đơn đã duyệt đủ cấp; buổi nghỉ chưa có đơn được duyệt vẫn hiện là vắng.</p>
    <p class="msg warn" x-show="monthly.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${monthly.unmarked_fridays.map(dmy).join(', ')}.`"></span> <a x-show="can('hr')" :href="`?page=lich_truc&month=${monthly.month}`">Đánh dấu</a></p>
    <details class="msg warn" x-show="monthly.no_code.length">
      <summary x-text="`${monthly.no_code.length} người chưa có mã chấm công nên chưa tính được`"></summary>
      <p x-text="monthly.no_code.join(', ')"></p>
    </details>
    <p class="muted" x-text="`${monthly.rows.length} người. Đơn vị là giờ; dấu … là chưa kết luận. Bấm vào tên để xem cách tính.`"></p>
    <div class="table wide"><table>
      <thead><tr><th>Mã</th><th>Tên</th><th class="num">Mức chuẩn</th><th class="num">Tổng giờ</th><th class="num">Vượt mức</th><th class="num">Thiếu</th><th class="num">Làm thêm<br>ngoài lịch</th><th class="num">Làm thêm<br>ngày lễ</th><th>Ca trực</th><th class="num">Lỗi nhẹ</th><th class="num">Lỗi trên<br>5 phút</th><th class="num">Điểm trừ<br>gợi ý</th><th>Cần xử lý</th></tr></thead>
      <tbody>
        <template x-for="r in monthly.rows" :key="r.employee_id">
          <tr>
            <td x-text="r.code"></td>
            <td><button type="button" class="link" :disabled="busy" @click="open(r)" x-text="r.name"></button></td>
            <td class="num" x-text="h(r.standard)"></td><td class="num" x-text="h(r.total)"></td><td class="num" x-text="h(r.excess)"></td><td class="num" x-text="h(r.shortage_left)"></td>
            <td class="num" x-text="h(r.outside_left)"></td><td class="num" x-text="h(r.holiday_overtime)"></td><td x-text="duties(r)"></td>
            <td class="num" x-text="r.light"></td><td class="num" x-text="r.heavy"></td><td class="num" x-text="r.points ?? '…'"></td>
            <td><div class="muted" x-show="r.open.length" x-text="openText(r)"></div><template x-for="t in todo(r)" :key="t"><div x-text="t"></div></template></td>
          </tr>
        </template>
        <tr x-show="!monthly.rows.length"><td colspan="13">Không có nhân viên phù hợp.</td></tr>
      </tbody>
    </table></div>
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
          <p><a :href="`?page=bang_cong&from=${detail.month}-01&to=${detail.days.at(-1)?.date ?? detail.month + '-01'}&q=${encodeURIComponent(detail.employee.code)}`">Xem lượt chấm từng ngày</a></p>
        </div>
      </template>
    </section>
  </div>
</template>
</div>
