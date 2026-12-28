# 业务与数据设计

归庭是单酒店 Web 应用。宾客端与员工端通过同一 Yii 应用访问 MySQL，服务端渲染首屏，局部操作通过 JSON 或表单提交。员工与宾客使用独立的登录身份和访问规则。

## 请求处理与类设计

| 职责 | 实现 | 边界 |
|---|---|---|
| 路由和身份 | [应用入口](../hsytt/hotel.php)、[HTTP 基类](../hsytt/admin/components/HotelHttpController.php)、[权限矩阵](../hsytt/admin/services/hotel/HotelAuth.php) | 限制可用控制器、请求方法和 CSRF；员工按操作授权，宾客按订单归属授权。 |
| 业务事务 | [业务服务](../hsytt/admin/services/hotel/)、[事务入口](../hsytt/admin/services/hotel/HotelTransaction.php) | 关键写入先锁营业日状态行，在同一事务内复核库存或账务，再记录操作日志。单酒店写操作会排队。 |
| 持久化 | [ActiveRecord 实体](../hsytt/models/hotel/)、[迁移](../hsytt/database/migrate.php) | 实体声明关联与校验；跨表汇总使用参数绑定的数据库查询。 |
| 页面 | [视图](../hsytt/admin/views/)、[脚本](../hsytt/static/hotel/js/) | 选择、预览、即时提示；最终价格、权限和状态以服务端为准。 |

## 一次住宿的记录

| 记录 | 关系与约束 |
|---|---|
| `orders` → `order_rooms` → `guests` | 一张订单包含一个或多个住宿分段。在线预订只占房型名额，`room_id` 允许为空；换房或变价续住保留旧段及其住客。 |
| `room_types` → `rooms`、`room_rate_rules` | 库存按 `[入住, 离店)` 内同时占用峰值判断；具体房间另查区间冲突与清扫、维修状态。初始分段保存入住日有效价格。 |
| `customer_accounts`、`members`、`guest_profiles` | 分别代表登录账号、会员权益和长期住客档案。`profile_reviews` 保存成对核对结果，不自动合并历史。 |
| `service_records` → `expense_items` | 送餐完成后按确认金额入账。普通宾客投诉可离店后继续处理；未结住中房务需先完成或取消。 |
| `night_audits` → `daily_statements` → `daily_statement_items` | 每个营业日一个夜审任务，房费按分段和日期去重。日报冻结后不受最终会员优惠影响。 |
| `payments`、`bills` | 每笔收付独立记账，退款指向原收款。整单结账前要求应收等于收款减退款。每单最多一张最终账单。 |

完整结构由 [SQL 脚本](../hsytt/database/schema/) 与迁移函数共同定义，含 26 张表、342 个字段。可从[独立测试库生成字段字典](../CONTRIBUTING.md#更新字段字典)。

## 关键接口

请求路径为 `hotel.php?r=控制器/动作`。写操作使用 POST，响应包含 `success`、`message`、`data`、`errors`。常见错误为 401 未登录、403 权限或令牌问题、404 无可访问记录、405 方法不允许、409 状态冲突、422 数据校验失败。

| 接口 | 关键调用与验证 |
|---|---|
| `GET hotelReservation/available` | `findAvailableRooms` 查询具体房间，`quotes` 返回房型上限和价格。 |
| `POST hotelPortal/pay` | `bookWithPrepayment` 在一个事务内建立订单、分段和模拟预付；同一对请求标识可重试。 |
| `POST hotelStay/checkIn` | `stayDocument` 按入住营业日核龄，`checkIn` 统一办理本次分房、住客登记和实收押金。 |
| `POST hotelPortal/complaint` | `customerRooms` 限制为本人的在住房间且净收款大于零；提交时再次复核。 |
| `POST hotelNightAudit/run` | `run` 核对当前营业日，生成缺失房费、冻结日报、推进营业日。 |
| `POST hotelBilling/recordPayment` | 住中结算页提交已确认的收款方式和本期金额。服务端重新计算 `stageDue`，在住状态和房间占用保持有效。 |
| `POST hotelCheckout/settle` | `settleCheckout` 核对未完房务、补记房费、结算会员优惠、平账并生成清扫单。 |
| `GET hotelStay/history` | 先匹配订单再分页加载房间与脱敏住客；不同身份按权限查看账务及历史。 |

## 对账示例

预订预付（`prepayment`）可以抵扣已入账消费；前台实收的入住押金（`deposit`）留到最终结账。两类收款都计入整单净收，退款按原流水用途冲回。例如已入账消费 380 元，有预付 100 元、入住押金 300 元，则住中可结 280 元。若此时直接退房且无其他费用和优惠，净收为 400 元，需退 20 元。若先完成住中结算，再按相同条件退房，净收为 680 元，需退 300 元。

退房预览的间夜数取未冲销的已入账房费与待补记房费之和。两间房各住一晚计两间夜；同一营业日换房后立即退房，原房当日房费冲回，只计新房当晚。退房优惠以单独调整项入账。送餐从客房部工单确认金额；当前岗位未开放手工录入杂费与自由冲销。

## 统计边界

房型热度按有效初始订单去重，支持按计划入住日或下单日统计。连住、换房与续住不会虚增新预订。入住率按当前启用房量计算；营业收入按费用营业日统计，押金不计收入。收退款按登记时间统计，账单按结账时间统计。时间策略中的逾时规则用于预览，不代表已经自动入账。
