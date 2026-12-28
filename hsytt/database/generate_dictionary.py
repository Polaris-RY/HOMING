"""Generate the field dictionary from export_schema.php output, without customer data."""
import json
from pathlib import Path

root = Path(__file__).resolve().parents[2]
schema = json.loads((root / 'hsytt/runtime/hotel-v2-test/schema.json').read_text('utf-8'))
doc = root / 'hsytt/runtime/hotel-v2-test/data-dictionary.md'
meaning = {
    'service_id':'关联离店清扫工单，经住宿分段定位原订单', 'storage_location':'内部保管位置',
    'found_by':'登记物品的客房部员工', 'found_at':'物品登记保管时间',
    'contacted_at':'前台确认已联系客人的时间', 'returned_at':'核实归还时间', 'returned_by':'办理归还的前台员工',
    'rating':'会员评分 1–5 星，未评价为空', 'review_text':'会员自愿填写的离店建议，最多500字',
    'reviewed_at':'评价提交时间，未评价为空',
    'profile_id':'核对档案中编号较小的档案ID', 'other_id':'另一份宾客档案ID',
    'decision':'pending待核实 / duplicate确认重复 / different不同人', 'reviewed_by':'最近核对或重置核对状态的员工ID',
    'opening_float':'本班接收备用金', 'cash_receipts':'本班现金收款', 'cash_refunds':'本班现金退款',
    'day_of_week':'星期一至星期日，取值 1–7', 'season_code':'价格方案编码', 'rate':'当晚约定单价（元）',
    'effective_from':'规则起始日（含）', 'effective_to':'规则截止日（含）；空表示未指定截止日期',
    'checkin_time':'常规入住时刻', 'checkout_time':'常规退房时刻', 'late_grace_time':'延迟离店宽限截止时刻',
    'late_charge_mode':'none 不加收 / next_night 超时加一晚（用于预览）', 'service_fee_rate':'预留服务费率',
    'expected_cash':'交班预计现金', 'counted_cash':'交班实点现金', 'cash_variance':'实际与预计现金的差额',
    'id':'内部主键；通常自增，不当作业务编号',
    'created_at':'记录创建时间', 'updated_at':'记录最近修改时间',
    'created_by':'创建员工ID；线上创建可为空', 'updated_by':'最近修改员工ID',
    'username':'登录账号，唯一', 'password_hash':'标准密码散列，不保存明文密码',
    'real_name':'员工姓名', 'display_name':'客户显示名', 'phone':'联系电话',
    'role':'admin管理员 / reception前台 / housekeeping客房部（清扫、维修、送餐） / marketing营销 / manager经理',
    'building':'客房所在楼栋', 'guest_id':'本次入住登记ID', 'author_id':'追加备注的前台员工', 'note':'当次服务备注，不自动覆盖长期偏好',
    'closed_at':'确认交班时间', 'last_log_id':'本班已统计操作日志最大ID', 'last_payment_id':'本班已统计收退款最大ID',
    'arrivals':'本人办理入住单数', 'departures':'本人办理退房单数', 'receipts':'本班收款总额', 'refunds':'本班退款总额', 'handover':'交给下一班的说明',
    'status':'业务状态，取值见本表说明', 'last_login_at':'最后成功登录时间',
    'type_code':'房型业务代码，唯一', 'type_name':'房型名称', 'bed_description':'床型说明',
    'max_guests':'该房型每间最多入住人数', 'base_price':'当前房型每晚基础价（元）',
    'default_deposit':'建议入住押金（元）；不代表已收款', 'description':'用途/内容说明',
    'room_no':'酒店实际房号，唯一', 'room_type_id':'关联房型ID', 'floor':'楼层',
    'current_status':'vacant空净 / occupied在住 / cleaning待清扫 / maintenance维修',
    'care_status':'clean净房 / dirty待清洁 / inspected空净已查房；结合主房态显示 VC、VD、OC、OD、OO、OS 与 OK 标记',
    'is_enabled':'1启用、0停用；独立于实时房态', 'remark':'业务备注',
    'member_no':'会员业务编号，唯一', 'name':'姓名', 'level_code':'会员等级代码',
    'discount_rate':'折扣系数，1不打折、0.9九折；具体生效时点见业务规则',
    'profile_no':'长期宾客档案编号，唯一', 'salutation':'称呼',
    'document_no_hash':'证件类型+号码的检索摘要；不向普通页面返回',
    'birthday':'生日，可为空', 'vip_level':'服务等级：normal/vip/svip（与会员折扣分开）',
    'pillow_pref':'枕头偏好', 'bath_pref':'沐浴偏好', 'beverage_pref':'饮品偏好',
    'diet_pref':'饮食禁忌/喜好', 'room_pref':'楼层、安静、房间布置等偏好',
    'birthday_amenities_json':'生日礼遇项目及状态的JSON文本', 'history_note':'服务历史备注',
    'member_id':'关联会员权益档案ID，非会员为空',
    'guest_profile_id':'关联长期宾客档案ID，未核验关联可为空',
    'order_no':'订单业务编号，唯一', 'request_key':'客户端业务幂等请求标识，唯一',
    'request_fingerprint':'预订身份和规范化参数摘要；拒绝同键换用户/参数',
    'order_type':'individual散客 / group团队', 'group_name':'团队名称；团队必填',
    'contact_name':'预订联系人姓名，不等于每位实际住客', 'contact_phone':'预订联系人电话',
    'member_level_snapshot':'最终结账时核定的会员等级快照',
    'planned_checkin_date':'预订入住日，含当晚', 'planned_checkout_date':'计划离店日，不含当晚',
    'actual_checkin_at':'实际办理入住时间', 'actual_checkout_at':'实际办理离店/结束分段时间',
    'source':'来源，具体枚举见本表说明', 'customer_account_id':'线上订单所属客户账号ID',
    'expected_arrival_time':'预计到店时刻，如18:30，仅接待提示',
    'cancelled_at':'取消时间',
    'cancel_reason':'取消原因', 'order_id':'所属订单ID',
    'room_id':'具体客房ID',
    'room_no_snapshot':'具体房号快照；预订尚未分房时为空',
    'room_type_name_snapshot':'预订/建段时的房型名称快照',
    'max_guests_snapshot':'建段时入住人数上限快照',
    'previous_segment_id':'换房/续住前一个分段ID；初始段为空',
    'segment_reason':'initial初始 / room_change换房 / extension变价续住',
    'planned_start_date':'分段占用开始日，含', 'planned_end_date':'分段占用结束日，不含；同日换房旧段可零晚',
    'nightly_rate':'此住宿分段的每晚原价快照', 'change_reason':'换房/续住/提前离店原因',
    'order_room_id':'所关联的预订/住宿分段ID',
    'document_type':'id_card身份证 / passport护照 / other其他',
    'document_no_encrypted':'证件号码密文；不通过普通接口返回',
    'document_no_masked':'脱敏证件号，用于一般业务展示',
    'is_primary':'每间每次分段恰好一名主要住客，1是、0否',
    'checkin_at':'该住客在此分段的登记/迁入时间', 'checkout_at':'该住客结束此分段时间',
    'previous_guest_id':'换房/续住迁移前住客记录ID，保留轨迹',
    'service_no':'服务工单编号，唯一',
    'service_type':'cleaning清扫 / maintenance维修 / meal送餐 / celebration礼遇 / complaint客户投诉',
    'service_scene':'in_stay住中 / checkout_cleaning离店清扫 / vacant_room空房服务',
    'scheduled_time':'预约服务时间提示文本', 'priority':'优先级normal/urgent',
    'assigned_to':'指派员工ID', 'requested_by':'发起工单员工ID；客户工单为空', 'requested_customer_id':'提交客户工单的客户账号ID',
    'complaint_type':'maintenance维修 / cleaning清扫 / other其他', 'problem_location':'客户填写的问题具体位置', 'photo_path':'客户上传的现场图片相对路径', 'customer_visible':'1客户可在本人订单查看，0内部工单',
    'started_at':'开始执行时间',
    'completed_at':'完成时间', 'handled_by':'实际处理员工ID', 'result_note':'处理结果/取消说明',
    'audit_no':'夜审业务编号，唯一', 'business_date':'入账/关闭的酒店营业日期；不一定等于自然日',
    'attempt_count':'夜审尝试次数，失败后重试累计', 'finished_at':'本次夜审结束时间',
    'operator_id':'操作员工ID', 'generated_count':'本次夜审新生成房费笔数',
    'generated_original_total':'本次夜审新增房费原价之和',
    'generated_receivable_total':'本次夜审新增房费应收之和；不是酒店全部当日收入',
    'error_message':'夜审失败原因', 'expense_no':'费用流水业务编号，唯一',
    'service_record_id':'关联服务工单ID，无工单的费用可为空', 'night_audit_id':'产生/冻结该记录的夜审ID',
    'entry_type':'charge正常消费 / reversal冲销 / discount最终优惠调整',
    'reversal_of_id':'被全额冲销的原费用ID；唯一，禁止重复冲销',
    'category':'room房费 / food餐饮 / misc杂费 / adjustment结账优惠调整',
    'item_name':'消费或调整项目名称快照', 'service_date':'实际服务/住宿所属日期',
    'quantity':'数量；费用计算使用定点小数', 'unit_price':'原价单价（元）',
    'original_amount':'原价金额；冲销为负，优惠调整为0',
    'discount_amount':'优惠金额；结账优惠通常为正',
    'receivable_amount':'应收金额=原价−优惠；冲销/优惠调整可为负',
    'charge_key':'唯一计费键；ROOM:段ID:日期或MEMBER:订单ID，防止重复房费/优惠',
    'bill_no':'最终账单业务编号，唯一', 'original_total':'消费原价合计',
    'discount_total':'优惠合计', 'receivable_total':'应收合计=原价合计−优惠合计',
    'receipt_total':'实际收款累计', 'refund_total':'实际退款累计',
    'net_received_total':'实际净收=收款累计−退款累计', 'prepared_by':'创建账单员工ID',
    'settled_by':'结账员工ID', 'settled_at':'最终结账时间',
    'settle_request_key':'最终结账幂等标识，唯一', 'payment_no':'资金流水编号，唯一',
    'bill_id':'关联最终账单ID；结账前可为空，结账时统一关联',
    'direction':'receipt收款 / refund退款',
    'purpose':'prepayment定金预付 / deposit押金 / settlement补收 / deposit_return退余款 / cancellation_refund取消退款',
    'amount':'已确认实际收/退款金额，始终为正',
    'method':'cash现金 / bank_card刷卡 / transfer线下转账',
    'external_reference':'线下凭证/POS/转账参考号，不代表接入支付渠道',
    'original_payment_id':'退款对应的原收款流水ID', 'paid_at':'实际登记收付发生时间',
    'operator_name':'操作人姓名快照或客户/SYSTEM标识',
    'module':'业务类别 basic/reservation/service/settlement/auth/portal/profile',
    'action':'操作动作代码', 'target_type':'被操作实体/表名', 'target_id':'被操作记录ID',
    'request_id':'本次请求追踪编号', 'result':'success成功 / failed失败',
    'before_data':'脱敏后的变更前JSON', 'after_data':'脱敏后的变更后JSON',
    'ip_address':'请求来源IP', 'open_business_date':'当前开放营业日；仅成功夜审后推进',
    'statement_id':'关联每日账单ID', 'expense_item_id':'被快照的原费用流水ID，唯一',
    'message':'站内通知内容', 'read_at':'客户已读时间；NULL未读',
}
statuses = {
    'users':'active启用 / disabled停用', 'customer_accounts':'active启用 / disabled停用',
    'room_types':'active销售 / disabled停售', 'members':'active有效 / disabled停用',
    'orders':'reserved已预订 / checked_in在住 / checked_out退房 / cancelled取消',
    'order_rooms':'reserved名额/预分房/未来续住 / active在住 / ended已结束 / cancelled已取消',
    'service_records':'pending待处理 / processing处理中 / completed完成 / cancelled取消',
    'night_audits':'running执行中 / completed完成 / failed失败', 'bills':'draft草稿 / settled已结账',
}
special = {
    ('order_rooms','room_id'):'所分配的客房ID；线上预订到店分房前可为空',
    ('service_records','room_id'):'工单对应客房ID；新住中工单须与实际住宿分段一致',
    ('service_records','requested_customer_id'):'宾客提交时记录其账号ID；应用层核对订单归属',
    ('payments','operator_id'):'实际收付经办员工ID；线上演示预付可为空',
    ('operation_logs','operator_id'):'操作员工ID；系统或宾客操作可为空',
    ('shift_reports','started_at'):'本班统计起点，结合上次交班的流水和日志编号去重',
    ('shift_reports','business_date'):'确认交班时的开放营业日',
    ('lost_items','item_name'):'物品名称或特征，仅供内部核对',
    ('lost_items','read_at'):'客户首次确认已读时间',
    ('departure_feedback','read_at'):'首次确认已读或提交评价的时间；无记录表示未读',
    ('departure_feedback','order_id'):'已离店订单，一单最多一条交互记录',
    ('orders','source'):'frontdesk前台 / phone电话 / online客户在线',
    ('expense_items','source'):'manual手工 / night_audit夜审 / checkout退房补记或优惠 / reversal冲销',
    ('orders','discount_rate'):'最终结账折扣快照；新订单默认1，预订不锁定折后价',
    ('order_rooms','discount_rate'):'兼容旧版本字段；新段固定1，会员优惠在退房另记',
    ('members','discount_rate'):'会员当前权益折扣；由营销部维护，最终结账时读取',
    ('hotel_business_state','id'):'固定值1；单酒店业务写事务先锁此行',
    ('daily_statements','receivable_total'):'本营业日消费净额快照，不代表现金收款或最终待付金额',
    ('daily_statements','night_audit_id'):'冻结此每日账单的夜审批次ID',
    ('guest_profiles','document_no_hash'):'已核验证件摘要，供跨入住匹配；现有结构为普通检索索引',
    ('profile_reviews','reviewed_at'):'最近核对或重置核对状态的时间',
}
order = ['users','room_types','rooms','members','customer_accounts','guest_profiles','orders',
         'order_rooms','guests','service_records','expense_items','payments','bills','night_audits',
         'hotel_business_state','daily_statements','daily_statement_items','customer_notifications','operation_logs','departure_feedback','lost_items','guest_notes','shift_reports','room_rate_rules','stay_rate_policies','profile_reviews']
if set(order) != set(schema):
    raise SystemExit('Unexpected schema. Check migrations and re-export the test database metadata.')
lines = ['# 归庭 · 数据字典', '', '来源：MySQL 结构元数据。PK 为主键，FK 为外键。金额单位为元。', '']
field_count = 0
for i, name in enumerate(order, 1):
    table = schema[name]
    lines.extend([f'## 表 3-{i}　`{name}` — {table["comment"]}', '',
                  '| 字段名称 | 含义 | 数据类型 | 定义 |', '|---|---|---|---|'])
    foreign = {fk['COLUMN_NAME']: fk for fk in table['foreign_keys']}
    for column in table['columns']:
        key = column['COLUMN_NAME']
        description = special.get((name, key)) or meaning[key]
        if key == 'status':
            description = statuses[name]
        rules = ['可空' if column['IS_NULLABLE'] == 'YES' else '非空']
        if column['COLUMN_KEY'] == 'PRI': rules.append('PK')
        if key in foreign:
            rules.append(f'FK→{foreign[key]["REFERENCED_TABLE_NAME"]}.{foreign[key]["REFERENCED_COLUMN_NAME"]}')
        default = column['COLUMN_DEFAULT']
        if column['EXTRA'] == 'auto_increment':
            default = '自增'
        elif default is None:
            default = 'NULL' if column['IS_NULLABLE'] == 'YES' else '—'
        if default != '—': rules.append('自增' if default == '自增' else f'默认值 {default}')
        lines.append(f'| `{key}` | {description} | `{column["COLUMN_TYPE"]}` | {"；".join(rules)} |')
        field_count += 1
    lines.extend(['', '索引与唯一约束：', ''])
    for index in table['indexes']:
        kind = '主键' if index['INDEX_NAME'] == 'PRIMARY' else ('唯一' if not int(index['NON_UNIQUE']) else '普通')
        lines.append(f'- {kind} `{index["INDEX_NAME"]}`：`{index["columns_list"]}`。')
    lines.append('')
doc.write_text('\n'.join(lines), 'utf-8')
print(f'Dictionary written: {len(order)} tables, {field_count} fields; all fields have descriptions.')
