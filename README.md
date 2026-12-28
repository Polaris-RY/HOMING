# 归庭 · HOMING 酒店管理系统

> 推门是客，再来是归人。

面向中小型酒店的 Web 应用，基于 **PHP 8.0 · Yii 1.1.19 · MySQL 8.0**。宾客和五类员工共用同一笔住宿订单，从查房、预订、入住到退房、清扫和回访均可追溯。

**[启动演示酒店](hsytt/database/README.md#独立演示酒店)** · 11 种房型、60 间客房、244 笔合成订单、35 个已夜审营业日。可从热门房型查到对应订单，也可从每日营收查到原始费用和收退款流水。

[快速启动](#快速启动) · [数据与业务设计](docs/architecture.md) · [部署与演示](hsytt/database/README.md) · [开发与测试](CONTRIBUTING.md)

![归庭庭院入口](hsytt/static/hotel/photos/courtyard.jpg)

## 一次住宿，两个入口

| 使用者 | 可以完成的工作 |
| --- | --- |
| 宾客 | 查看房型和余量、模拟支付预付金、查询本人订单、提交住中问题、查看账单和离店纪念卡 |
| 前台 | 按房号预订、核验证件、按偏好分房、办理入住和换房续住、收退款、结账、交班、历史查询 |
| 客房部 | 处理清扫、维修、送餐和生日礼遇工单，登记遗留物品并查房验收 |
| 营销部 | 维护房型、客房、星期房价和会员权益，核对重复档案，安排生日关怀 |
| 值班经理 | 核对异常、关闭营业日、查看入住率与营业收入、导出 CSV、阅读反馈 |
| 系统管理员 | 管理员工账号、分配岗位，查看账号操作日志 |

<p>
  <img src="hsytt/static/hotel/photos/STD.jpg" alt="庭院标准双床房" width="32%" />
  <img src="hsytt/static/hotel/photos/DLX.jpg" alt="观海豪华大床房" width="32%" />
  <img src="hsytt/static/hotel/photos/SUITE.jpg" alt="云台双卧套房" width="32%" />
</p>

## 快速启动

已验证环境：**PHP 8.0.30**（`pdo_mysql`、`bcmath`、`mbstring`、`openssl`、`fileinfo`）与 **MySQL 8.0.45**。仓库包含 Yii 框架和前端静态资源，无需 Composer、Node.js 或其他业务数据库。以下为 PowerShell 示例，假定 `php` 已加入 PATH。

### 1. 克隆并生成本地配置

```powershell
git clone https://github.com/Polaris-RY/HOMING.git
cd HOMING
php hsytt/database/configure.php
```

打开生成的 `hsytt/include/hotel_config.php`，在 `db` 中填写本机 MySQL 的 `host`、`port`、`username`、`password`。首次建库需具备建库、建表和修改表结构权限。配置脚本自动生成两把独立随机密钥，已有配置会原样保留。迁移已有数据库时需沿用与原库配套的本地密钥。

### 2. 初始化带历史订单的演示库并启动

```powershell
$env:HOTEL_ENV = 'demo'
php hsytt/database/init_db.php --env=demo
php -S 127.0.0.1:18092 -t hsytt hsytt/database/serve.php
```

首次运行通过业务服务生成 `hotel_management_demo` 的历史记录，等待初始化完成后再启动 Web 服务。重复执行保留演示进度。日后启动只需设置环境变量并执行最后一行。如需无订单的初始环境，请按[空白开店步骤](hsytt/database/README.md#第一次部署)建立独立开发库。

### 3. 登录体验

打开首次导入输出的 **`Local logins:`** 文件查看每个账号的随机初始密码。Windows 下位于 `%LOCALAPPDATA%`，其他环境通常在 `$HOME` 下。密码文件不要放进项目。

| 入口 | 示例账号 |
| --- | --- |
| [宾客在线预订](http://127.0.0.1:18092/hotel.php?r=hotelPortal/index) | `linzhou`（金卡）、`suyue`（银卡）、`chenmo`（普通会员）、`annan`（非会员） |
| [员工工作台](http://127.0.0.1:18092/hotel.php?r=hotelAuth/login) | `front`（前台）、`house`（客房部）、`market`（营销）、`manager`（经理）、`admin`（管理员） |

**首次体验**：用 `manager` 进入「经营报表」，选择近 30 天，点击房型查看去重后的订单。打开已结账订单，对照房间轨迹、费用来源、资金流水和最终账单。[更多场景与合成入住资料 →](hsytt/database/README.md)

## 实现要点

- **房型库存与物理房态分开**：预订阶段按 `[入住日, 离店日)` 逐晚判断房型余量，到店再选择全程可用的具体房号。团队订单和换房、续住共用住宿分段。
- **费用与资金分开**：房费、餐饮、冲销、会员优惠计入费用；押金、补收和退款计入资金流水。结账重算并核对差额，日报保留夜审时的快照。
- **从初见到再来**：按核验过的住客档案提供分房建议，生日礼遇进入工单。离店后依据已结账单展示积分和纪念卡，遗留物品通过原清扫单追溯订单。
- **业务边界**：单酒店、整单结账、站内通知；线上收款为模拟流程，不接入支付网关。按本项目规则，每位登记住客在入住营业日均须年满 18 周岁。PHP 内置服务器仅用于本地开发与演示。

## 代码导航

```text
hsytt/
├── hotel.php                     Web 入口
├── admin/
│   ├── config/                   应用、品牌、会员配置
│   ├── components/               客户与员工基类、路由白名单
│   ├── controllers/              请求与响应
│   ├── services/hotel/           库存、住宿、夜审、结账等业务规则
│   └── views/                    PHP 视图和布局
├── models/hotel/                 Yii ActiveRecord 实体
├── include/                      配置样例与环境变量加载
├── database/                     初始化、迁移、开业资料与测试
├── static/hotel/                 样式、交互脚本、客房照片
└── framework/                    随仓库提供的 Yii 1.1.19
```

## 文档和测试

- [配置、建库、开业名册与完整演示](hsytt/database/README.md)
- [开发与回归测试](CONTRIBUTING.md) · [测试源码](hsytt/database/tests/) · [照片规格](hsytt/static/hotel/photos/README.md)
- [架构、接口与数据库](docs/architecture.md) · [增量脚本](hsytt/database/schema/) · [生成数据字典](CONTRIBUTING.md#更新字段字典)

第三方框架使用 [Yii 1.1.19 的 BSD 许可](hsytt/framework/LICENSE)，框架内其他依赖的声明保留在对应目录中。
