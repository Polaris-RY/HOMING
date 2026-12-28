<details class="stay-request">
  <summary>投诉与客房服务</summary>
  <form class="portal-form complaint-form" action="<?= $this->createUrl('hotelPortal/complaint') ?>" method="post" enctype="multipart/form-data">
    <input type="hidden" name="order_id" value="<?= $orderId ?>">
    <input type="hidden" name="_csrf" value="<?= CHtml::encode(HotelAuth::csrfToken()) ?>">
    <?php if (count($rooms)===1): $room=reset($rooms); ?>
      <input type="hidden" name="order_room_id" value="<?= (int)$room['id'] ?>">
      <p>当前房间：<strong><?= CHtml::encode($room['room_no_snapshot'].' 房 · '.$room['room_type_name_snapshot']) ?></strong></p>
    <?php else: ?>
      <label>在住房间
        <select name="order_room_id" required>
          <option value="">请选择发生问题的房间</option>
          <?php foreach ($rooms as $room): ?>
            <option value="<?= (int)$room['id'] ?>"><?= CHtml::encode($room['room_no_snapshot'].' 房 · '.$room['room_type_name_snapshot']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <label>问题类型
      <select name="complaint_type">
        <option value="maintenance">设施报修</option>
        <option value="cleaning">清扫问题</option>
        <option value="other">其他投诉</option>
      </select>
    </label>
    <label>具体位置<input name="problem_location" maxlength="200" placeholder="如：卫生间洗手台下方" required></label>
    <label>问题描述<textarea name="description" required maxlength="1000" rows="3" placeholder="请描述发生了什么"></textarea></label>
    <label>现场图片（报修和清扫必传，其他投诉选填，最大 5 MB）
      <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
    </label>
    <button type="submit" class="btn btn-primary">提交问题</button>
    <div role="status"></div>
  </form>
</details>
