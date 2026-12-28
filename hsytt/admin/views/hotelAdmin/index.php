<?php
$isAdmin = HotelAuth::can('admin.manage', $staff);
$editRooms = HotelAuth::can('rooms.write',$staff);
$editMembers = HotelAuth::can('member.create_edit',$staff);
$roleLabels = HotelUser::roleLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">System Configuration</div>
    <h1><?= $isAdmin ? '员工与岗位权限' : ($editRooms ? '客房与会员' : '客房与会员 · 只读') ?></h1>
    <?php if(!$isAdmin): ?><div class="row"><a class="trace-link" href="#types">房型与定价</a><a class="trace-link" href="#rooms">客房数量</a><a class="trace-link" href="#members">会员管理</a></div><?php endif; ?>
  </div>
</div>
<div id="adminNotice"></div>
<?php if (!$isAdmin && $rateRules && HotelAuth::can('rates.view',$staff)): ?>
<section class="panel"><div class="phead"><h2>每周房价规则</h2><small><?= HotelAuth::can('rates.policy',$staff)?'营销部维护，前台只读取已生效价格':'当前生效价格' ?></small></div>
<div class="scroll"><table class="tbl" data-filter="搜索房价规则中的房型"><thead><tr><th>房型</th><th>周一</th><th>周二</th><th>周三</th><th>周四</th><th>周五</th><th>周六</th><th>周日</th><th>操作</th></tr></thead><tbody>
<?php $byType=[];foreach($rateRules as $rr)$byType[$rr['room_type_id']][$rr['day_of_week']]=$rr;foreach($byType as $typeId=>$days): ?><tr><td><?= CHtml::encode($days[1]['type_name']??'') ?></td><?php for($d=1;$d<=7;$d++): ?><td>¥<?= CHtml::encode($days[$d]['rate']??'-') ?></td><?php endfor; ?><td><?php if(HotelAuth::can('rates.policy',$staff)): ?><button class="btn btn-ghost btn-sm" data-rate="<?= $typeId ?>">调整</button><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
</div></section>
<script>document.querySelectorAll('[data-rate]').forEach(function(b){b.onclick=function(){var rate=prompt('请输入该房型本周统一调整后的房价（仅演示当前星期规则）：');if(!rate)return;HotelApp.postJson('<?= $this->createUrl('hotelAdmin/saveRateRule') ?>',{room_type_id:b.dataset.rate,day_of_week:new Date().getDay()||7,rate:rate,reason:'营销部周期调价'},{button:b,notice:document.getElementById('adminNotice')}).then(()=>location.reload()).catch(()=>{});};});</script>
<?php endif; ?>

<?php if ($isAdmin): ?>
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
    <table class="tbl" data-filter="员工姓名 / 登录账号 / 岗位">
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
            <td><button type="button" class="btn btn-ghost btn-sm" onclick='fillUser(<?= CHtml::encode(json_encode(array("id"=>$u->id,"username"=>$u->username,"real_name"=>$u->real_name,"role"=>$u->role,"status"=>$u->status))) ?>)'>编辑</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<section class="panel" id="accountLogs"><h2>账号操作记录</h2>
<?php $this->renderPartial('//layouts/hotel_search',['field'=>'log_q','keyword'=>$logQuery,'hint'=>'经办人 / 动作 / 账号 / 日期','anchor'=>'accountLogs']); ?>
<?php if (!$accountLogs): ?><p class="empty">没有匹配的账号操作</p><?php endif; ?>
<?php foreach($accountLogs as $log): ?>
  <p><?= CHtml::encode("$log->created_at · $log->operator_name · $log->action · #$log->target_id · $log->result") ?></p>
<?php endforeach; ?>
<?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$logPage,'pageField'=>'log_page','params'=>['log_q'=>$logQuery],'anchor'=>'accountLogs']); ?>
</section>
<?php endif; if (HotelAuth::can('rates.view',$staff)): ?>
<div class="panel" id="types">
  <div class="phead"><h2>房型与标准房价</h2><a class="btn btn-ghost" href="#rooms">客房 · <?= count($rooms) ?></a></div>
  <?php if ($editRooms): ?>
  <form id="rtForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="rt_id" value="0" />
    <div class="fgroup"><label>编码</label><input name="type_code" id="rt_code" required /><span class="ferr" data-err-for="type_code"></span></div>
    <div class="fgroup"><label>名称</label><input name="type_name" id="rt_name" required /><span class="ferr" data-err-for="type_name"></span></div>
    <div class="fgroup"><label>床型</label><input name="bed_description" id="rt_beds" maxlength="100" /></div>
    <div class="fgroup"><label>对客说明</label><input name="description" id="rt_desc" maxlength="500" /></div>
    <div class="fgroup"><label>最大人数</label><input type="number" name="max_guests" id="rt_max" value="2" min="1" required /><span class="ferr" data-err-for="max_guests"></span></div>
    <div class="fgroup"><label>标准每晚原价</label><input type="number" step="0.01" name="base_price" id="rt_price" required /><span class="ferr" data-err-for="base_price"></span></div>
    <div class="fgroup"><label>每间押金</label><input type="number" step="0.01" name="default_deposit" id="rt_dep" value="500.00" /><span class="ferr" data-err-for="default_deposit"></span></div>
    <div class="fgroup"><label>状态</label><select name="status" id="rt_status"><option value="active">启用</option><option value="disabled">停用</option></select></div>
    <div class="fgroup"><label>调价原因</label><input name="reason" maxlength="200" placeholder="更改标准房价时必填"></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存房型</button></div>
  </form>
  <?php endif; ?>
  <div class="scroll">
    <table class="tbl" data-filter="房型编码 / 名称 / 房价">
      <thead><tr><th>编码</th><th>名称</th><th>上限</th><th>标准房价</th><th>每间押金</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($roomTypes as $rt): ?>
          <tr>
            <td><?php echo CHtml::encode($rt->type_code); ?></td>
            <td><?php echo CHtml::encode($rt->type_name); ?></td>
            <td><?php echo (int)$rt->max_guests; ?> 人</td>
            <td class="serif">¥<?php echo CHtml::encode($rt->base_price); ?></td>
            <td>¥<?php echo CHtml::encode($rt->default_deposit); ?></td>
            <td><span class="tag <?php echo $rt->status === 'active' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo $rt->status === 'active' ? '启用' : '停用'; ?></span></td>
            <td><?php if ($editRooms): ?><button type="button" class="btn btn-ghost btn-sm" onclick='fillRt(<?php echo CHtml::encode(json_encode($rt->attributes)); ?>)'>编辑</button><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel" id="rooms">
  <div class="phead"><h2>客房档案</h2></div>
  <?php if ($editRooms): ?>
  <form id="rmForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="rm_id" value="0" />
    <div class="fgroup"><label>房号</label><input name="room_no" id="rm_no" required /><span class="ferr" data-err-for="room_no"></span></div>
    <div class="fgroup"><label>房型</label>
      <select name="room_type_id" id="rm_type">
        <?php foreach ($roomTypes as $rt): ?><option value="<?php echo (int)$rt->id; ?>"><?php echo CHtml::encode($rt->type_name); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup"><label>楼栋</label><input name="building" id="rm_building" maxlength="24" value="主楼"></div>
    <div class="fgroup"><label>楼层</label><input name="floor" id="rm_floor" /></div>
    <div class="fgroup"><label>房名与分房提示</label><input name="remark" id="rm_remark" maxlength="500" /></div>
    <div class="fgroup"><label>是否启用</label><select name="is_enabled" id="rm_enabled"><option value="1">启用</option><option value="0">停用</option></select></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存客房</button></div>
  </form>
  <?php endif; ?>
  <div class="scroll">
    <table class="tbl" data-filter="房号 / 楼栋 / 房型 / 房态">
      <thead><tr><th>房号</th><th>房型</th><th>楼层</th><th>当前房态</th><th>启用</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($rooms as $r): ?>
          <tr>
            <td><b><?php echo CHtml::encode($r->room_no); ?></b> <?php echo CHtml::encode($r->remark); ?></td>
            <td><?php echo CHtml::encode($r->roomType ? $r->roomType->type_name : ''); ?></td>
            <td><?= CHtml::encode($r->building.' · '.$r->floor) ?></td>
            <td><?= CHtml::encode($r->pmsLabel) ?></td>
            <td><?php echo (int)$r->is_enabled === 1 ? '启用' : '停用'; ?></td>
            <td><?php if ($editRooms): ?><button type="button" class="btn btn-ghost btn-sm" onclick='fillRm(<?php echo CHtml::encode(json_encode($r->attributes)); ?>)'>编辑</button><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if (HotelAuth::can('member.view',$staff)): ?>
<div class="panel" id="members">
  <div class="phead"><h2>会员档案与折扣</h2><a class="trace-link" href="<?= $this->createUrl('hotelProfile/index') ?>#profilePairs">核对重复宾客档案 ↗</a></div>
  <?php $this->renderPartial('//layouts/hotel_search',['field'=>'member_q','keyword'=>$memberQuery,'hint'=>'会员号 / 姓名 / 手机 / 等级','anchor'=>'members']); ?>
  <p class="list-hint">此处按会员卡显示。宾客档案记录实际入住人，一位会员可能对应多份待核实的同名档案。</p>
  <?php if ($editMembers): ?>
  <form id="memForm" class="form-grid" style="margin-bottom:16px">
    <input type="hidden" name="id" id="m_id" value="0" />
    <div class="fgroup"><label>会员编号（留空自动生成）</label><input name="member_no" id="m_no" /></div>
    <div class="fgroup"><label>会员姓名</label><input name="name" id="m_name" required /><span class="ferr" data-err-for="name"></span></div>
    <div class="fgroup"><label>联系电话</label><input type="tel" name="phone" id="m_phone" maxlength="30" pattern="<?= GuestInput::PHONE_PATTERN ?>" title="<?= GuestInput::PHONE_HINT ?>" required /><span class="ferr" data-err-for="phone"></span></div>
    <?php if (HotelAuth::can('member.discount',$staff)): ?>
      <div class="fgroup"><label>等级</label><select name="level_code" id="m_level"><option value="normal">普通</option><option value="silver">银卡</option><option value="gold">金卡</option></select></div>
      <div class="fgroup"><label>房费折扣率（0.9000=九折）</label><input name="discount_rate" id="m_rate" value="1.0000" /><span class="ferr" data-err-for="discount_rate"></span></div>
      <div class="fgroup"><label>状态</label><select name="status" id="m_status"><option value="active">启用</option><option value="disabled">停用</option></select></div>
    <?php endif; ?>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存会员</button></div>
  </form>
  <?php endif; ?>
  <div class="scroll">
    <table class="tbl">
      <thead><tr><th>会员号</th><th>姓名</th><th>手机号</th><th>等级</th><th>房费折扣</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($members as $m): ?>
          <tr>
            <td><?php echo CHtml::encode($m->member_no); ?></td>
            <td><?php echo CHtml::encode($m->name); ?></td>
            <td><?php echo CHtml::encode($m->phone); ?></td>
            <td><?= CHtml::encode(Yii::app()->params['memberLevels'][$m->level_code]['label'] ?? $m->level_code) ?></td>
            <td><?php echo CHtml::encode($m->discount_rate); ?></td>
            <td><span class="tag <?php echo $m->status === 'active' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo $m->status === 'active' ? '启用' : '停用'; ?></span></td>
            <td><div class="row"><a class="trace-link" href="<?= CHtml::encode($this->createUrl('hotelProfile/index',['q'=>$m->name])) ?>">查同名档案</a>
              <?php if ($editMembers): ?><button type="button" class="btn btn-ghost btn-sm" onclick='fillMem(<?= CHtml::encode(json_encode($m->attributes)) ?>)'>编辑会员</button><?php endif; ?></div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$members): ?><tr><td colspan="7" class="empty">没有符合条件的会员</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$memberPage,'params'=>['member_q'=>$memberQuery],'anchor'=>'members']); ?>
</div>

<?php endif; ?>
<script>
function fillUser(d){u_id.value=d.id;u_username.value=d.username;u_real_name.value=d.real_name;u_role.value=d.role;u_status.value=d.status;u_password.value='';}
function fillRt(d){rt_id.value=d.id;rt_code.value=d.type_code;rt_name.value=d.type_name;rt_beds.value=d.bed_description||'';rt_desc.value=d.description||'';rt_max.value=d.max_guests;rt_price.value=d.base_price;rt_dep.value=d.default_deposit;rt_status.value=d.status;}
function fillRm(d){rm_id.value=d.id;rm_no.value=d.room_no;rm_type.value=d.room_type_id;rm_building.value=d.building;rm_floor.value=d.floor||'';rm_remark.value=d.remark||'';rm_enabled.value=d.is_enabled;}
function fillMem(d){m_id.value=d.id;m_no.value=d.member_no;m_no.readOnly=true;m_name.value=d.name;m_phone.value=d.phone;if(window.m_level){m_level.value=d.level_code;m_rate.value=d.discount_rate;m_status.value=d.status;}}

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
  reset.onclick = function(){ f.reset(); f.elements.namedItem('id').value = '0'; reset.hidden = true; notice.replaceChildren(); if(formId==='memForm') m_no.readOnly=false; };
  section.querySelector('table').addEventListener('click', function(e){
    if (!e.target.closest('button')) return;
    reset.hidden = false;
    HotelApp.showNotice(notice, true, '正在编辑记录 #' + f.elements.namedItem('id').value);
    section.scrollIntoView({block:'start'});
  });
  HotelApp.bindJsonForm(f, url, {
    notice,
    onSuccess() {
      history.replaceState(null, '', '#' + section.id);
      setTimeout(() => location.reload(), 500);
    }
  });
}
bindForm('userForm', '<?php echo $this->createUrl('hotelAdmin/saveUser'); ?>');
bindForm('rtForm', '<?php echo $this->createUrl('hotelAdmin/saveRoomType'); ?>');
bindForm('rmForm', '<?php echo $this->createUrl('hotelAdmin/saveRoom'); ?>');
bindForm('memForm', '<?php echo $this->createUrl('hotelAdmin/saveMember'); ?>');
</script>
