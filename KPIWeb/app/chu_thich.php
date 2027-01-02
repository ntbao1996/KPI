<?php // Chú thích các ký hiệu đang dùng; cần markBox() trong js/ham_chung.js.?>
<p class="marks-key" x-show="marks"><template x-for="m in marks?.items ?? []" :key="m.key"><span><span class="tag" :class="tint(m.color)" :style="paint(m.color)" x-text="m.code"></span> <span x-text="m.name"></span></span></template><span class="muted">Thêm /2 là một buổi.</span></p>
