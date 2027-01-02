<p role="group" aria-label="Cách xem" x-show="data?.reviewer">
  <template x-for="[key, label] in Object.entries(VIEWS)" :key="key"><button type="button" :class="{ alt: view !== key }" :aria-pressed="view === key" :disabled="busy" @click="show(key)" x-text="label" :data-icon="({ mine: 'nguoi', todo: 'cho', done: 'duyet' })[key]"></button></template>
</p>
<form class="row" x-show="view !== 'todo'" @submit.prevent="load()">
  <label>Tháng<input type="month" x-model="month" required></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
</form>
<template x-if="data">
  <div>
    <p class="msg warn" x-show="!data.linked" x-text="data.reviewer ? 'Tài khoản này chưa gắn với nhân viên nào nên không xử lý được phản hồi. Gắn ở trang Tài khoản.' : 'Tài khoản này chưa gắn với nhân viên nào nên không có thông báo. Nhờ quản trị gắn ở trang Tài khoản.'"></p>
<?php require __DIR__.'/cong_cua_toi.php' ?>
    <h2 x-show="view === 'mine'">Đi trễ, về sớm</h2>
    <p class="muted" x-show="view === 'mine'" x-text="`Các lần đi trễ, về sớm bị tính lỗi từ ${dmy(data.from)}. Có lý do thì bấm Phản hồi trước khi tháng được chốt.`"></p>
    <div class="table"><table>
      <thead><tr><th x-show="view !== 'mine'">Nhân viên</th><th>Ngày</th><th>Nội dung</th><th x-show="view !== 'done'">Giờ lịch</th><th x-show="view !== 'done'">Giờ chấm</th><th x-show="view !== 'done'">Mức</th><th>Phản hồi</th><th x-show="view !== 'todo'">Kết quả</th><th></th></tr></thead>
      <tbody>
        <template x-for="x in cut(data.rows, 'list')" :key="`${x.employee_id}-${x.date}-${x.session}-${x.kind}`"><tr>
          <td x-show="view !== 'mine'"><strong x-text="x.name"></strong><div class="muted" x-text="x.department"></div></td>
          <td><span x-text="dmy(x.date)"></span> <span class="tag mau-do" x-show="view === 'mine' && x.is_new">Mới</span></td>
          <td x-text="`${x.session === 'am' ? 'Sáng' : 'Chiều'} ${x.kind === 'late' ? 'đi trễ' : 'về sớm'} ${x.minutes} phút`"></td>
          <td x-show="view !== 'done'" x-text="x.due"></td><td x-show="view !== 'done'" x-text="x.at"></td>
          <td x-show="view !== 'done'"><span class="tag" :class="tint(x.color ?? 'xam')" :style="paint(x.color ?? 'xam')" x-text="x.label"></span></td>
          <td><span x-text="x.reason ?? 'Chưa phản hồi'" :class="{ muted: !x.reason }"></span><div class="muted" x-show="x.sent_at" x-text="x.sent_at && `${x.sent_at.slice(11)} ${dmy(x.sent_at)}`"></div></td>
          <td x-show="view !== 'todo'"><template x-if="x.decision"><div><span class="tag" :class="x.decision === 'waived' ? 'mau-xanh_la' : 'mau-xam'" x-text="x.decision === 'waived' ? 'Không ghi nhận' : 'Vẫn ghi nhận'"></span> <span x-text="x.note"></span><div class="muted" x-text="signed(x.decided_by, x.decided_at)"></div></div></template><span class="muted" x-show="!x.decision" x-text="x.reason ? 'Chờ xử lý' : ''"></span></td>
          <td>
            <button type="button" :class="{ alt: x.reason }" x-show="view === 'mine' && !x.decision" :disabled="busy" @click="openBox(x, 'reply')" x-text="x.reason ? 'Sửa' : 'Phản hồi'" :data-icon="x.reason ? 'sua' : 'gui'"></button>
            <button type="button" class="alt" x-show="view === 'mine' && x.reason && !x.decision" :disabled="busy" @click="withdraw(x)" data-icon="lui">Rút</button>
            <button type="button" x-show="view === 'todo'" :disabled="busy" @click="openBox(x, 'decide')" data-icon="duyet">Xử lý</button>
            <button type="button" class="alt" x-show="view === 'done'" :disabled="busy" @click="undo(x)" data-icon="lui" title="Hủy kết quả xử lý">Hủy</button>
          </td>
        </tr></template>
        <tr x-show="!data.rows.length"><td colspan="9" x-text="emptyText()"></td></tr>
      </tbody>
    </table></div>
<?php phan_trang('data.rows', 'list') ?>
<?php require __DIR__.'/lich_thang.php' ?>
  </div>
</template>
<?php require __DIR__.'/../app/hop_tre_som.php' ?>
