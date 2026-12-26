<template x-if="data">
  <div>
    <template x-if="data.unknown_codes.length">
      <details class="msg warn" :open="f.show === 'unidentified'">
        <summary x-text="`${data.unknown_codes.length} mã có lượt chấm nhưng chưa biết của ai`"></summary>
        <p>Mở nhân viên tương ứng rồi điền mã vào ô "Mã chấm công".</p>
        <ul><template x-for="u in data.unknown_codes" :key="u.code"><li x-text="`Mã ${u.code}${u.name ? ', tên trên máy: ' + u.name : ''}, ${u.total} lượt, gần nhất ${dmy(u.last_at)} ${hms(u.last_at)}`"></li></template></ul>
      </details>
    </template>
    <form class="row" @submit.prevent="load()">
      <label>Mã hoặc tên<input x-model="f.q"></label>
      <label>Hiện<select x-model="f.show"><template x-for="[key, label] in Object.entries(data.filters)" :key="key"><option :value="key" :selected="key === f.show" x-text="label"></option></template></select></label>
      <button>Xem</button>
    </form>
    <p class="muted"><span x-text="`${data.employees.length} người.`"></span> <a href="?page=don_vi">Số lượt chấm theo đơn vị</a></p>
    <div class="table"><table>
      <thead><tr><th>Mã chấm công</th><th>Tên</th><th>Khoa/phòng</th><th>Nhóm</th><th>Lượt/ngày</th><th>Người chấm ABC</th><th></th></tr></thead>
      <tbody>
        <template x-for="e in data.employees" :key="e.id">
          <tr>
            <td><span :class="{ muted: !e.code }" x-text="e.code ?? 'chưa có'"></span></td>
            <td><span x-text="e.name || '(không tên)'"></span> <span class="muted" x-show="e.left_on" x-text="`nghỉ từ sau ${dmy(e.left_on)}`"></span></td>
            <td x-text="e.department"></td><td x-text="e.group"></td><td x-text="e.daily_punches"></td><td x-text="e.evaluator"></td>
            <td><a :href="`?page=sua_nhan_vien&id=${e.id}`">Sửa</a></td>
          </tr>
        </template>
        <tr x-show="!data.employees.length"><td colspan="7">Không có nhân viên phù hợp.</td></tr>
      </tbody>
    </table></div>
  </div>
</template>
