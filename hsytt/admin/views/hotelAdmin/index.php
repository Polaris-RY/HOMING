<?php
$isAdmin = HotelAuth::can('admin.manage', $staff);
$roleLabels = HotelUser::roleLabels();
$roomStatusLabels = HotelRoom::statusLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">System Configuration</div>
    <h1>基础资料与权限配置</h1>
  </div>
</div>
<div id="adminNotice"></div>

<?php if ($isAdmin): ?>
<nav class="row section-links" aria-label="基础配置分区">
  <a class="btn btn-ghost" href="#employees">员工 · <?php echo count($users); ?></a>
  <a class="btn btn-ghost" href="#types">房型 · <?php echo count($roomTypes); ?></a>
  <a class="btn btn-ghost" href="#rooms">客房 · <?php echo count($rooms); ?></a>
  <a class="btn btn-ghost" href="#members">会员 · <?php echo count($members); ?></a>
</nav>
<div class="panel" id="employees">
  <div class="phead"><h2>1. 员工账号与角色</h2></div>
  <form id="userForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="u_id" value="0" />
    <div class="fgroup"><label>登录账号</label><input name="username" id="u_username" required /><span class="ferr" data-err-for="username"></span></div>
    <div class="fgroup"><label>员工姓名</label><input name="real_name" id="u_real_name" required /><span class="ferr" data-err-for="real_name"></span></div>
    <div class="fgroup"><label>角色</label>
      <select name="role" id="u_role">
        <?php foreach ($roleLabels as $rk => $rl): ?><option value="<?php echo $rk; ?>"><?php echo CHtml::encode($rl); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup"><label>状态</label>
      <select name="status" id="u_status"><option value="active">启用</option><option value="disabled">停用</option></select>
    </div>
    <div class="fgroup"><label>密码（新增必填，编辑留空不改）</label><input type="password" name="password" id="u_password" /><span class="ferr" data-err-for="password"></span></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存员工</button></div>
  </form>
  <div class="scroll">
    <table class="tbl">
      <thead><tr><th>ID</th><th>账号</th><th>姓名</th><th>角色</th><th>状态</th><th>最近登录</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><?php echo (int)$u->id; ?></td>
            <td><?php echo CHtml::encode($u->username); ?></td>
            <td><?php echo CHtml::encode($u->real_name); ?></td>
            <td><?php echo CHtml::encode($roleLabels[$u->role] ?? $u->role); ?></td>
            <td><span class="tag <?php echo $u->status === 'active' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo $u->status === 'active' ? '启用' : '停用'; ?></span></td>
            <td><?php echo CHtml::encode($u->last_login_at ?: '-'); ?></td>
            <td><button type="button" class="btn btn-ghost btn-sm" onclick='fillUser(<?php echo json_encode(array("id"=>$u->id,"username"=>$u->username,"real_name"=>$u->real_name,"role"=>$u->role,"status"=>$u->status)); ?>)'>编辑</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel" id="types">
  <div class="phead"><h2>2. 房型与标准房价</h2></div>
  <form id="rtForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="rt_id" value="0" />
    <div class="fgroup"><label>编码</label><input name="type_code" id="rt_code" required /><span class="ferr" data-err-for="type_code"></span></div>
    <div class="fgroup"><label>名称</label><input name="type_name" id="rt_name" required /><span class="ferr" data-err-for="type_name"></span></div>
    <div class="fgroup"><label>床型</label><input name="bed_description" id="rt_beds" maxlength="100" /></div>
    <div class="fgroup"><label>对客说明</label><input name="description" id="rt_desc" maxlength="500" /></div>
    <div class="fgroup"><label>最大人数</label><input type="number" name="max_guests" id="rt_max" value="2" min="1" required /><span class="ferr" data-err-for="max_guests"></span></div>
    <div class="fgroup"><label>标准每晚原价</label><input type="number" step="0.01" name="base_price" id="rt_price" required /><span class="ferr" data-err-for="base_price"></span></div>
    <div class="fgroup"><label>建议押金</label><input type="number" step="0.01" name="default_deposit" id="rt_dep" value="500.00" /><span class="ferr" data-err-for="default_deposit"></span></div>
    <div class="fgroup"><label>状态</label><select name="status" id="rt_status"><option value="active">启用</option><option value="disabled">停用</option></select></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存房型</button></div>
  </form>
  <div class="scroll">
    <table class="tbl">
      <thead><tr><th>编码</th><th>名称</th><th>上限</th><th>标准房价</th><th>建议押金</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($roomTypes as $rt): ?>
          <tr>
            <td><?php echo CHtml::encode($rt->type_code); ?></td>
            <td><?php echo CHtml::encode($rt->type_name); ?></td>
            <td><?php echo (int)$rt->max_guests; ?> 人</td>
            <td class="serif">¥<?php echo CHtml::encode($rt->base_price); ?></td>
            <td>¥<?php echo CHtml::encode($rt->default_deposit); ?></td>
            <td><span class="tag <?php echo $rt->status === 'active' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo $rt->status === 'active' ? '启用' : '停用'; ?></span></td>
            <td><button type="button" class="btn btn-ghost btn-sm" onclick='fillRt(<?php echo CHtml::encode(json_encode($rt->attributes)); ?>)'>编辑</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel" id="rooms">
  <div class="phead"><h2>3. 客房档案管理</h2></div>
  <form id="rmForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="rm_id" value="0" />
    <div class="fgroup"><label>房号</label><input name="room_no" id="rm_no" required /><span class="ferr" data-err-for="room_no"></span></div>
    <div class="fgroup"><label>房型</label>
      <select name="room_type_id" id="rm_type">
        <?php foreach ($roomTypes as $rt): ?><option value="<?php echo (int)$rt->id; ?>"><?php echo CHtml::encode($rt->type_name); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup"><label>楼层</label><input name="floor" id="rm_floor" /></div>
    <div class="fgroup"><label>房名与分房提示</label><input name="remark" id="rm_remark" maxlength="500" /></div>
    <div class="fgroup"><label>是否启用</label><select name="is_enabled" id="rm_enabled"><option value="1">启用</option><option value="0">停用</option></select></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存客房</button></div>
  </form>
  <div class="scroll">
    <table class="tbl">
      <thead><tr><th>房号</th><th>房型</th><th>楼层</th><th>当前房态</th><th>启用</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($rooms as $r): ?>
          <tr>
            <td><b><?php echo CHtml::encode($r->room_no); ?></b> <?php echo CHtml::encode($r->remark); ?></td>
            <td><?php echo CHtml::encode($r->roomType ? $r->roomType->type_name : ''); ?></td>
            <td><?php echo CHtml::encode($r->floor ?: '-'); ?></td>
            <td><?php echo CHtml::encode($roomStatusLabels[$r->current_status] ?? $r->current_status); ?></td>
            <td><?php echo (int)$r->is_enabled === 1 ? '启用' : '停用'; ?></td>
            <td><button type="button" class="btn btn-ghost btn-sm" onclick='fillRm(<?php echo CHtml::encode(json_encode($r->attributes)); ?>)'>编辑</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="panel" id="members">
  <div class="phead"><h2>4. 会员档案与折扣（仅管理员可调等级与折扣率）</h2></div>
  <form id="memForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="m_id" value="0" />
    <div class="fgroup"><label>会员编号（留空自动生成）</label><input name="member_no" id="m_no" /></div>
    <div class="fgroup"><label>会员姓名</label><input name="name" id="m_name" required /><span class="ferr" data-err-for="name"></span></div>
    <div class="fgroup"><label>联系电话</label><input name="phone" id="m_phone" required /><span class="ferr" data-err-for="phone"></span></div>
    <?php if ($isAdmin): ?>
      <div class="fgroup"><label>等级</label><select name="level_code" id="m_level"><option value="normal">普通</option><option value="silver">银卡</option><option value="gold">金卡</option></select></div>
      <div class="fgroup"><label>房费折扣率（0.9000=九折）</label><input name="discount_rate" id="m_rate" value="1.0000" /><span class="ferr" data-err-for="discount_rate"></span></div>
      <div class="fgroup"><label>状态</label><select name="status" id="m_status"><option value="active">启用</option><option value="disabled">停用</option></select></div>
    <?php endif; ?>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存会员</button></div>
  </form>
  <div class="scroll">
    <table class="tbl">
      <thead><tr><th>会员号</th><th>姓名</th><th>手机号</th><th>等级</th><th>房费折扣</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($members as $m): ?>
          <tr>
            <td><?php echo CHtml::encode($m->member_no); ?></td>
            <td><?php echo CHtml::encode($m->name); ?></td>
            <td><?php echo CHtml::encode($m->phone); ?></td>
            <td><?php echo CHtml::encode($m->level_code); ?></td>
            <td><?php echo CHtml::encode($m->discount_rate); ?></td>
            <td><span class="tag <?php echo $m->status === 'active' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo $m->status === 'active' ? '启用' : '停用'; ?></span></td>
            <td><button type="button" class="btn btn-ghost btn-sm" onclick='fillMem(<?php echo json_encode($m->attributes); ?>)'>编辑</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function fillUser(d){u_id.value=d.id;u_username.value=d.username;u_real_name.value=d.real_name;u_role.value=d.role;u_status.value=d.status;u_password.value='';}
function fillRt(d){rt_id.value=d.id;rt_code.value=d.type_code;rt_name.value=d.type_name;rt_beds.value=d.bed_description||'';rt_desc.value=d.description||'';rt_max.value=d.max_guests;rt_price.value=d.base_price;rt_dep.value=d.default_deposit;rt_status.value=d.status;}
function fillRm(d){rm_id.value=d.id;rm_no.value=d.room_no;rm_type.value=d.room_type_id;rm_floor.value=d.floor||'';rm_remark.value=d.remark||'';rm_enabled.value=d.is_enabled;}
function fillMem(d){m_id.value=d.id;m_no.value=d.member_no;m_name.value=d.name;m_phone.value=d.phone;if(window.m_level){m_level.value=d.level_code;m_rate.value=d.discount_rate;m_status.value=d.status;}}

function bindForm(formId, url){
  var f = document.getElementById(formId);
  if(!f) return;
  var section = f.closest('.panel');
  var notice = document.createElement('div');
  notice.setAttribute('role','status');
  f.before(notice);
  var reset = document.createElement('button');
  reset.type = 'button'; reset.className = 'btn btn-ghost btn-sm'; reset.textContent = '退出编辑，新增记录'; reset.hidden = true;
  section.querySelector('.phead').appendChild(reset);
  reset.onclick = function(){ f.reset(); f.elements.namedItem('id').value = '0'; reset.hidden = true; notice.replaceChildren(); };
  section.querySelector('table').addEventListener('click', function(e){
    if (!e.target.closest('button')) return;
    reset.hidden = false;
    HotelApp.showNotice(notice, true, '正在编辑记录 #' + f.elements.namedItem('id').value);
    section.scrollIntoView({block:'start'});
  });
  f.addEventListener('submit', function(e){
    e.preventDefault();
    var data = {};
    new FormData(f).forEach(function(v, k){ data[k] = v; });
    HotelApp.postJson(url, data, {
      form: f,
      button: f.querySelector('button[type="submit"]'),
      notice: notice
    }).then(function(){ history.replaceState(null, '', '#' + section.id); setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
}
bindForm('userForm', '<?php echo $this->createUrl('hotelAdmin/saveUser'); ?>');
bindForm('rtForm', '<?php echo $this->createUrl('hotelAdmin/saveRoomType'); ?>');
bindForm('rmForm', '<?php echo $this->createUrl('hotelAdmin/saveRoom'); ?>');
bindForm('memForm', '<?php echo $this->createUrl('hotelAdmin/saveMember'); ?>');
</script>
