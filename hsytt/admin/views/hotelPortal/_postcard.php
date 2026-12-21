<article class="postcard">
  <div class="postcard-art">
    <svg viewBox="0 0 360 270" role="img" aria-label="庭院外的远山、落日和归鸟">
      <circle cx="180" cy="135" r="122" fill="#efe4ce" stroke="#b69968"/>
      <clipPath id="garden-<?php echo (int)$msg['order_id']; ?>"><circle cx="180" cy="135" r="116"/></clipPath>
      <g clip-path="url(#garden-<?php echo (int)$msg['order_id']; ?>)">
        <circle cx="218" cy="98" r="34" fill="#c9774f"/>
        <path fill="#a3b09e" d="M45 160Q80 66 137 124T228 146T310 87V265H45Z"/>
        <path fill="#6c8878" d="M48 119Q108 126 145 167T233 161T314 139V268H48Z"/>
        <path fill="#2d534b" d="M45 171Q111 203 179 185T314 182V269H45Z"/>
        <g fill="none" stroke="#354e46" stroke-width="2" stroke-linecap="round">
          <path d="M119 77q10 -1 16 6q6 -10 17 -11M155 59q7 0 11 5q4 -7 12 -8"/>
        </g>
        <path fill="#f6ecd7" d="M117 209V156H241V209Z"/>
        <path fill="#243f3d" d="M92 151Q129 156 178 114Q228 156 265 151L240 164H116Z"/>
        <path fill="#a55d3b" d="M160 209V187a18 18 0 0 1 36 0V209Z"/>
        <path fill="#efcc83" stroke="#9e6946" stroke-width="3" d="M127 176h19v16h-19zM211 176h19v16h-19z"/>
        <path fill="#d5bf92" d="M166 209Q210 223 122 254H218Q247 226 190 209Z"/>
      </g>
    </svg>
    <div><?php echo CHtml::encode($brand['name'] . ' · ' . $brand['english']); ?></div>
  </div>
  <div class="postcard-letter">
    <div class="eyebrow">A stay to remember · 已离店</div>
    <h3><?php echo CHtml::encode($brand['motto']); ?></h3>
    <p>谢谢您把这一程留在<?php echo CHtml::encode($brand['name']); ?>。愿返程一路晴好，下次推门，仍有一盏灯为您亮着。</p>
    <div class="postcard-stay">
      <b><?php echo CHtml::encode($msg['planned_checkin_date']); ?> 入住 · 共 <?php echo (int)$msg['nights']; ?> 晚</b>
      <p><?php echo CHtml::encode($msg['rooms']); ?></p>
    </div>
    <div class="row postcard-total">实付 ¥<?php echo CHtml::encode($msg['net_received_total']); ?>
      <?php if ($msg['points'] !== null): ?><span class="tag tag-sage">本次 +<?php echo (int)$msg['points']; ?> 积分</span><?php endif; ?>
    </div>
    <small class="postcard-total"><?php echo CHtml::encode($msg['order_no']); ?></small>
  </div>
</article>
