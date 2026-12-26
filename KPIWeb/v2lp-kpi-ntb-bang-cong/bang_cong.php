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
    <p class="msg warn" x-show="data.unmarked_fridays.length"><span x-text="`Thứ Sáu chưa đánh dấu mổ hay không mổ: ${data.unmarked_fridays.map(dmy).join(', ')}. Chưa kết luận trễ, sớm các ngày này.`"></span> <a :href="`?page=lich_truc&month=${(data.unmarked_fridays[0] ?? '').slice(0, 7)}`">Đánh dấu</a></p>
    <details class="msg warn" x-show="data.no_code.length">
      <summary x-text="`${data.no_code.length} người chưa có mã chấm công nên chưa tính được`"></summary>
      <p x-text="data.no_code.join(', ')"></p>
    </details>
    <p class="muted" x-text="`${rows.length} dòng. Giờ công tính theo lịch của buổi đủ lượt chấm, không gồm giờ trực.`"></p>
    <div class="table wide"><table>
      <thead><tr><th>Ngày</th><th>Mã</th><th>Tên</th><th>Giờ theo lịch</th><th>Lượt chấm</th><th>Trễ, sớm</th><th>Trực</th><th>Giờ công</th><th>Cần xem</th></tr></thead>
      <tbody>
        <template x-for="r in rows" :key="`${r.employee_id}-${r.date}`">
          <tr>
            <td x-text="`${weekday(r.date)} ${dmy(r.date)}`"></td><td x-text="r.code"></td><td x-text="r.name"></td>
            <td><template x-for="s in parts(r)" :key="s.key"><div><span x-text="`${s.name} ${s.from}–${s.to}`"></span> <span :class="bad(s.status) ? 'error' : 'muted'" x-show="s.label" x-text="s.label"></span></div></template></td>
            <td x-text="r.punches.join('  ')"></td>
            <td><template x-for="x in faults(r)" :key="x.text"><div :class="x.bad ? 'error' : 'muted'" x-text="x.text"></div></template></td>
            <td><span :class="{ error: bad(r.duty?.status) }" x-text="duty(r.duty)"></span></td>
            <td x-text="hours(r.work_minutes)"></td>
            <td><div class="error" x-show="r.review.length" x-text="`Lượt chưa rõ: ${r.review.join(', ')}`"></div><template x-for="n in r.notes" :key="n"><div class="warn" x-text="NOTES[n] ?? n"></div></template></td>
          </tr>
        </template>
        <tr x-show="!rows.length"><td colspan="9">Không có dữ liệu phù hợp.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
