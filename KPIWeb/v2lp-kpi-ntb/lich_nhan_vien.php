<template x-if="data">
  <form @submit.prevent="save()">
    <p class="muted" x-text="`${data.period.name}. Để trống cả hai ô nếu nghỉ buổi đó.`"></p>
    <div class="table"><table>
      <thead><tr><th></th><th>Sáng</th><th>Chiều</th></tr></thead>
      <tbody>
        <template x-for="r in data.rows" :key="r.key">
          <tr>
            <th x-text="r.label"></th>
<?php foreach (['am' => 'sáng', 'pm' => 'chiều'] as $session => $label) { ?>
            <td>
              <input type="time" :disabled="!can('schedules.edit')" x-model="slots[r.key + '-<?= $session ?>'].from" :aria-label="`${r.label} <?= $label ?>, từ`"> –
              <input type="time" :disabled="!can('schedules.edit')" x-model="slots[r.key + '-<?= $session ?>'].to" :aria-label="`${r.label} <?= $label ?>, đến`">
            </td>
<?php } ?>
          </tr>
        </template>
      </tbody>
    </table></div>
    <p class="actions"><button x-show="can('schedules.edit')" :disabled="busy" data-icon="luu">Lưu</button> <a :href="pageUrl({ page: 'lich_lam_viec', period: data.period.id })" data-icon="lui" title="Về bảng lịch">Quay lại</a></p>
  </form>
</template>
