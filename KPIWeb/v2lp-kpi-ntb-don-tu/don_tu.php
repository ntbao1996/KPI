<p role="group" aria-label="Cách xem">
  <template x-for="[key, label] in views" :key="key">
    <button type="button" :class="{ alt: view !== key }" :aria-pressed="view === key" :disabled="busy" @click="show(key)" x-text="label" :data-icon="({ mine: 'nguoi', todo: 'cho', all: 'ds' })[key]"></button>
  </template>
</p>
<form class="row" x-show="view !== 'todo'" @submit.prevent="reload()">
  <label>Tháng<input type="month" x-model="f.month" required></label>
  <label x-show="view === 'all'">Mã hoặc tên<input x-model="f.q" maxlength="150"></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
</form>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="!data.linked">Tài khoản này chưa gắn với nhân viên nào nên không gửi đơn cho mình và không duyệt đơn được. Nhờ quản trị gắn ở trang Tài khoản.</p>
    <div class="table"><table>
      <thead><tr><th x-show="view !== 'mine'">Nhân viên</th><th>Nội dung</th><th>Lý do</th><th>Trạng thái</th><th></th></tr></thead>
      <tbody>
        <template x-for="r in cut(data.rows, 'list')" :key="r.id">
          <tr>
            <td x-show="view !== 'mine'" x-text="r.name"></td>
            <td><span x-text="r.summary"></span><div class="warn" x-show="r.is_late">Đăng ký sau</div><div class="muted" x-show="r.entered_by" x-text="`Nhập hộ: ${r.entered_by}`"></div></td>
            <td x-text="r.reason"></td>
            <td><span x-text="r.status_text"></span><template x-for="h in r.history" :key="h"><div class="muted" x-text="h"></div></template></td>
            <td>
              <button type="button" class="alt" :disabled="busy" @click="open(r)" data-icon="xem">Xem</button>
              <button type="button" :disabled="busy" x-show="r.actions.includes('approve')" @click="decide(r, 'approve')" data-icon="duyet">Duyệt</button>
            </td>
          </tr>
        </template>
        <tr x-show="!data.rows.length"><td :colspan="view === 'mine' ? 4 : 5" x-text="view === 'todo' ? 'Không có đơn nào chờ bạn duyệt.' : 'Không có đơn nào trong tháng này.'"></td></tr>
      </tbody>
    </table></div>
<?php phan_trang('data.rows', 'list') ?>
  </div>
</template>
<section x-ref="detail">
  <template x-if="detail">
    <div>
      <h2 x-text="`${detail.entry.name}. ${detail.entry.summary}`"></h2>
      <p class="muted" x-text="`Gửi lúc ${detail.entry.sent_at.slice(11)} ${dmy(detail.entry.sent_at)}. ${detail.entry.status_text}. Lý do: ${detail.entry.reason}`"></p>
      <p class="msg warn" x-show="detail.exempt_and_overtime">Hôm này có cả đơn miễn trễ, sớm và đơn làm thêm. Hôm được miễn thì xem lại có tính làm thêm không.</p>
      <p class="msg warn" x-show="detail.day?.notes.includes('continuous')">Ngày này người khai làm liên tục từ 24 giờ.</p>
      <p class="muted" x-show="detail.entry.ends_on">Đơn nhiều ngày; bảng dưới là ngày đầu tiên.</p>
      <p x-show="!detail.day">Chưa có dữ liệu chấm công của ngày này.</p>
      <div class="table" x-show="detail.day"><table><tbody>
        <template x-for="[label, value] in facts()" :key="label"><tr><td x-text="label"></td><td x-text="value"></td></tr></template>
      </tbody></table></div>
      <form class="row" x-show="detail.entry.actions.length" @submit.prevent>
        <label>Ghi chú (bắt buộc khi từ chối, hủy)<input x-model="note" maxlength="255"></label>
        <template x-for="a in detail.entry.actions" :key="a"><button type="button" :class="{ alt: a !== 'approve' }" :disabled="busy" @click="decide(detail.entry, a, note)" x-text="ACTIONS[a]" :data-icon="({ approve: 'duyet', reject: 'tu_choi', withdraw: 'lui', cancel: 'dong' })[a]"></button></template>
      </form>
    </div>
  </template>
</section>
<template x-if="opt && (opt.employee_id || opt.people.length)">
  <div x-show="view !== 'todo'">
    <h2>Gửi đơn</h2>
    <form class="row" @submit.prevent="send()">
      <template x-if="opt.people.length"><label>Nhân viên<select x-model="form.employee_id" required @change="refresh()"><option value=""></option><template x-for="p in opt.people" :key="p.id"><option :value="p.id" :selected="p.id == form.employee_id" x-text="p.name"></option></template></select></label></template>
      <label>Loại đơn<select x-model="form.kind"><template x-for="[key, label] in Object.entries(opt.kinds)" :key="key"><option :value="key" x-text="label"></option></template></select></label>
      <template x-if="form.kind === 'leave'"><label>Loại nghỉ<select x-model="form.leave_type"><template x-for="[key, label] in Object.entries(opt.leaves)" :key="key"><option :value="key" :selected="key === form.leave_type" x-text="label"></option></template></select></label></template>
      <label><span x-text="form.kind === 'comp' ? 'Ngày nghỉ' : manyDays ? 'Từ ngày' : 'Ngày'"></span><input type="date" x-model="form.date" required @change="refresh()"></label>
      <template x-if="manyDays"><label>Đến ngày (nếu nghỉ nhiều ngày)<input type="date" x-model="form.ends_on" :min="form.date"></label></template>
      <template x-if="['leave', 'comp', 'exempt'].includes(form.kind) && !(manyDays && form.ends_on)"><label>Buổi<select x-model="form.session"><option value="am">Sáng</option><option value="pm">Chiều</option><option value="all">Cả ngày</option></select></label></template>
      <template x-if="form.kind === 'exempt'"><label>Miễn<select x-model="form.fault"><option value="late">Đi trễ</option><option value="early">Về sớm</option></select></label></template>
      <template x-if="form.kind === 'comp'"><label>Bù cho<select x-model="form.source" required><option value="" x-text="sources.length ? '' : 'Tháng này không còn buổi nghỉ bù'"></option><template x-for="s in sources" :key="s.key"><option :value="s.key" x-text="s.text"></option></template></select></label></template>
      <template x-if="['overtime', 'punch'].includes(form.kind)"><label><span x-text="form.kind === 'punch' ? 'Giờ thật của lượt thiếu' : 'Từ giờ'"></span><input type="time" x-model="form.from" required></label></template>
      <template x-if="form.kind === 'overtime'"><label>Đến giờ<input type="time" x-model="form.to" required></label></template>
      <label>Lý do<input x-model="form.reason" required maxlength="255"></label>
      <button :disabled="busy" data-icon="gui">Gửi đơn</button>
    </form>
    <p class="muted" x-text="HINTS[form.kind]"></p>
  </div>
</template>
