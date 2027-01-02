<?php // Hộp thoại phản hồi và xử lý một lần đi trễ, về sớm; phần xử lý ở faultBox() trong js/ham_chung.js.?>
<dialog class="modal small" x-ref="box" aria-labelledby="box-title">
  <template x-if="box">
  <form @submit.prevent="box.act === 'reply' ? sendFault('reply', box, { reason: box.text }) : sendFault('decide', box, { decision: 'waived', note: box.text })">
    <header><h2 id="box-title" x-text="box.act === 'reply' ? 'Phản hồi' : 'Xử lý trễ, sớm'"></h2><span class="muted" x-text="box.act === 'reply' ? '' : box.name"></span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <p><strong x-text="faultLine(box)"></strong><span class="muted" x-show="box.due" x-text="`. Giờ lịch ${box.due}, giờ chấm ${box.at}.`"></span></p>
      <p x-show="box.act === 'decide'" x-text="box.reason ? `Nhân viên phản hồi: ${box.reason}` : 'Nhân viên chưa phản hồi lần này.'"></p>
      <label><span x-text="box.act === 'reply' ? 'Lý do' : 'Lý do xử lý'"></span><input x-model="box.text" required maxlength="255" autofocus></label>
      <p class="muted" x-text="box.act === 'reply' ? 'Trưởng khoa phòng, nhân sự hoặc quản trị sẽ xử lý. Khi chưa ai xử lý thì sửa hoặc rút được.' : 'Không ghi nhận: lần này không tính lỗi, số phút vẫn hiện trên bảng công. Nhân viên thấy lý do xử lý.'"></p>
    </div>
    <footer>
      <button type="button" class="alt" @click="$refs.box.close()" data-icon="dong">Đóng</button>
      <button type="button" class="alt" x-show="box.act === 'decide' && box.reason" :disabled="busy" @click="$el.form.reportValidity() && sendFault('decide', box, { decision: 'kept', note: box.text })" data-icon="tu_choi" title="Lần này vẫn tính lỗi">Vẫn ghi nhận</button>
      <button :disabled="busy" x-text="box.act === 'reply' ? 'Gửi' : 'Không ghi nhận'" :data-icon="box.act === 'reply' ? 'gui' : 'duyet'"></button>
    </footer>
  </form>
  </template>
</dialog>
