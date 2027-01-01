<form class="row" @submit.prevent="run(() => load())">
  <label>Tháng<input type="month" x-model="month" required></label>
  <button :disabled="busy" data-icon="tim">Xem</button>
</form>
<template x-if="data">
  <div>
    <p class="muted">Ca trực từ 17:00 đến 07:00 hôm sau, ghi vào ngày vào trực. Ngày lễ, ngày mổ và ghi chú được lưu ngay khi sửa.</p>
    <div class="table"><table>
      <thead><tr><th>Ngày</th><th>Ngày lễ</th><th>Mổ</th><th>Ghi chú</th><th>Loại trực</th><th>Người trực</th></tr></thead>
      <tbody>
        <template x-for="d in data.days" :key="d.date">
          <tr>
            <td x-text="`${WEEKDAYS[d.weekday]} ${dmy(d.date)}`"></td>
            <td><input type="checkbox" x-model="d.is_holiday" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :aria-label="`${dmy(d.date)} là ngày lễ`"></td>
            <td><select x-model="d.surgery" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :class="{ warn: d.weekday === 5 && d.surgery === '' }" :aria-label="`Mổ ngày ${dmy(d.date)}`"><option value="">Chưa đánh dấu</option><option value="1">Có mổ</option><option value="0">Không mổ</option></select></td>
            <td><input x-model="d.note" maxlength="255" :disabled="busy || !can('calendar.edit')" @change="saveDay(d)" :aria-label="`Ghi chú ngày ${dmy(d.date)}`"></td>
            <td x-text="DUTY[d.duty_type]"></td>
            <td>
              <template x-for="p in d.duties" :key="p.id"><div><span x-text="p.name"></span> <button type="button" class="alt" x-show="can('calendar.delete')" :disabled="busy" @click="removeDuty(p.id)" :aria-label="`Xóa ca trực của ${p.name} ngày ${dmy(d.date)}`" data-icon="xoa">Xóa</button></div></template>
              <form class="inline" x-show="can('calendar.edit')" @submit.prevent="addDuty(d)">
                <select x-model="d.add" required :aria-label="`Thêm người trực ngày ${dmy(d.date)}`"><option value="">Thêm người…</option><template x-for="p in data.people" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select>
                <button :disabled="busy" x-show="d.add" data-icon="them">Thêm</button>
              </form>
            </td>
          </tr>
        </template>
      </tbody>
    </table></div>
  </div>
</template>
