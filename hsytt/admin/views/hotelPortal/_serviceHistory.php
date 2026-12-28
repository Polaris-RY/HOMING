<section class="complaint-list">
  <h3>服务记录 · <?= count($records) ?> 条</h3>
  <?php foreach ($records as $item): ?>
    <article id="service-<?= (int)$item['id'] ?>">
      <div class="row">
        <b><?= CHtml::encode(['maintenance'=>'设施报修','cleaning'=>'清扫问题','other'=>'其他投诉'][$item['complaint_type']] ?? '服务记录') ?>
          <?= $item['room_no'] ? ' · '.CHtml::encode($item['room_no']).' 房' : '' ?></b>
        <span class="tag tag-sage"><?= CHtml::encode(HotelServiceRecord::statusLabels()[$item['status']] ?? $item['status']) ?></span>
      </div>
      <small><?= CHtml::encode($item['created_at'].' · '.$item['service_no']) ?></small>
      <p><?= $item['problem_location'] ? CHtml::encode($item['problem_location']).' · ' : '' ?><?= nl2br(CHtml::encode($item['description'])) ?></p>
      <?php if ($item['photo_path']): ?><a href="<?= CHtml::encode(Yii::app()->request->baseUrl.$item['photo_path']) ?>" target="_blank" rel="noopener">查看现场图片 ↗</a><?php endif; ?>
      <?php if ($item['result_note']): ?><p>处理结果：<?= CHtml::encode($item['result_note']) ?></p><?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>
