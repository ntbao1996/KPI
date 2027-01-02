<?php // Hộp thoại Quy tắc ghi; phần xử lý ở markBox() trong js/ham_chung.js.?>
<dialog class="modal" x-ref="marks" aria-labelledby="marks-title">
  <template x-if="markForm">
  <form @submit.prevent="saveMarks()" x-data="{ edit: can('timesheets.marks') }">
    <header><h2 id="marks-title">Quy tắc ghi</h2><span class="muted">Dùng chung cho lịch làm việc, bảng công, đơn nghỉ và Excel</span></header>
    <div class="body">
      <template x-for="e in errors"><p class="msg error" x-text="e" role="alert"></p></template>
      <div class="table"><table class="plan rules marks-form">
        <thead><tr><th>Ký hiệu</th><th>Một buổi</th><th>Tên</th><th>Ghi chú</th><th>Hưởng lương</th><th x-show="edit">Màu</th><th x-show="edit"></th></tr></thead>
        <tbody><template x-for="(m, i) in markForm.items" :key="m.key ?? m.temp"><tr>
          <td><input class="code" :class="{ upper: m.group !== 'work' }" x-model="m.code" required :maxlength="m.group === 'work' ? 10 : 5" :disabled="!edit" :aria-label="`Ký hiệu dòng ${i + 1}`"></td>
          <td><span x-show="m.group !== 'work'" class="tag" :class="tint(m.color)" :style="paint(m.color)" x-text="`${m.code.toUpperCase() || '?'}/2`"></span></td>
          <td><input x-model="m.name" required maxlength="40" :disabled="!edit" :aria-label="`Tên của ${m.code}`"></td>
          <td><textarea x-model="m.note" maxlength="150" :rows="edit ? 3 : 2" :disabled="!edit" :aria-label="`Ghi chú của ${m.code}`"></textarea></td>
          <td><template x-if="m.group === 'leave'"><label class="check"><input type="checkbox" x-model="m.paid" :disabled="!edit"> <span x-text="m.paid ? 'Có' : 'Không'"></span></label></template><span class="muted" x-show="m.group !== 'leave'" title="Cách tính do web quy định, xem ghi chú">Cố định</span></td>
          <td x-show="edit"><div class="swatches" role="radiogroup" :aria-label="`Màu của ${m.code}`"><template x-if="m.group === 'work'"><input type="radio" class="tag none" :name="`mark-${m.key}`" x-effect="$el.checked = !m.color" @change="m.color = ''" aria-label="Không màu" title="Không màu"></template><template x-for="[key, label] in Object.entries(marks.colors)" :key="key"><input type="radio" class="tag" :class="tint(key)" :name="`mark-${m.key ?? m.temp}`" x-effect="$el.checked = key === m.color" @change="m.color = key" :aria-label="label" :title="label"></template><input type="color" :class="{ on: m.color[0] === '#' }" :value="m.color[0] === '#' ? m.color : '#1d70b8'" @input="m.color = $el.value" :aria-label="`Màu khác cho ${m.code}`" title="Chọn màu khác"></div></td>
          <td x-show="edit"><button type="button" class="alt" x-show="!m.locked" @click="markForm.items.splice(i, 1)" data-icon="xoa" :title="`Bỏ ${m.code}`">Bỏ</button></td>
        </tr></template></tbody>
      </table></div>
      <p x-show="edit"><button type="button" class="alt" x-show="markForm.items.length < 30" @click="addMark()" data-icon="them" title="Thêm một loại nghỉ, làm đơn nghỉ sẽ chọn được">Thêm loại nghỉ</button></p>
      <label x-show="edit && paidChanged()">Hưởng lương áp dụng từ ngày<input type="date" x-model="markForm.from" :required="paidChanged()"></label>
      <p class="muted">Nghỉ một buổi web tự ghi thêm /2. Loại nghỉ hưởng lương thì được cộng giờ công. Đổi ký hiệu, tên, màu thì mọi ngày đều hiện theo cách mới; đổi hưởng lương chỉ tính từ ngày áp dụng, tháng đã chốt không đổi.</p>
      <template x-if="marks.history.length"><div>
        <h3>Các lần đổi hưởng lương</h3>
        <div class="table"><table>
          <thead><tr><th>Áp dụng từ</th><th>Nội dung</th><th>Người đổi</th></tr></thead>
          <tbody><template x-for="(h, i) in marks.history" :key="i"><tr><td x-text="dmy(h.from)"></td><td class="wrap" x-text="Object.entries(h.paid).map(([key, paid]) => `${markOf(key).text}: ${paid ? 'hưởng lương' : 'không hưởng lương'}`).join(', ')"></td><td x-text="`${h.by}, ${h.at.slice(11)} ${dmy(h.at)}`"></td></tr></template></tbody>
        </table></div>
      </div></template>
    </div>
    <footer><button type="button" class="alt" @click="$refs.marks.close()" data-icon="dong">Đóng</button><button x-show="edit" :disabled="busy" data-icon="luu">Lưu</button></footer>
  </form>
  </template>
</dialog>
