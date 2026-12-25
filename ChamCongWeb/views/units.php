<p class="muted">Lấy theo từng người trước, rồi nhóm, rồi khoa/phòng. Không đặt ở đâu thì là 4 lượt.</p>
<template x-if="data">
  <form @submit.prevent="save()">
<?php foreach (['groups' => 'Nhóm', 'departments' => 'Khoa/phòng'] as $list => $label) { ?>
    <h2><?= $label ?></h2>
    <div class="table"><table><tbody>
      <template x-for="u in data.<?= $list ?>" :key="u.id">
        <tr><td x-text="u.name"></td><td><select x-model="u.punches_per_day" :aria-label="u.name"><option value="">Không đặt</option><option value="2">2 lượt</option><option value="4">4 lượt</option></select></td></tr>
      </template>
      <tr x-show="!data.<?= $list ?>.length"><td>Chưa có.</td></tr>
    </tbody></table></div>
<?php } ?>
    <p><button :disabled="busy">Lưu</button></p>
  </form>
</template>
