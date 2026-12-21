# 归庭 · HOMING

> 推门是客，再来是归人。

面向中小型酒店的双入口管理系统。客人在线选择房型，前台到店分房，客房部接单，经理按营业日夜审。四个岗位和客户使用同一笔订单，从预订、住宿到离店回访都能追溯。

[快速启动](#快速启动) · [开店与演示](hsytt/database/README.md) · [业务与数据字典](项目协作/酒店系统业务数据流与数据库字段.md) · [设计图](项目协作/归庭设计图底稿.md) · [开发与测试](CONTRIBUTING.md)

![归庭庭院入口](hsytt/static/hotel/photos/courtyard.jpg)

## 一次住宿，两个入口

| 使用者 | 可以完成的工作 |
| --- | --- |
| 宾客 | 看房型照片、查逐晚余量、预订或取消、查本人账单、收取纪念卡、查看积分与评价 |
| 前台 | 查看今日抵离、核验证件、按偏好分房、换房续住、记账、收退款、退房和打印 |
| 客房部 | 接收清扫、维修、送餐和生日礼遇工单，登记遗留物品 |
| 值班经理 | 核对异常、关闭营业日、查看入住率与营业收入、导出 CSV、阅读反馈 |
| 系统管理员 | 维护员工、房型房价、客房及会员权益，查看操作日志 |

<p>
  <img src="hsytt/static/hotel/photos/STD.jpg" alt="庭院标准双床房" width="32%" />
  <img src="hsytt/static/hotel/photos/DLX.jpg" alt="观海豪华大床房" width="32%" />
  <img src="hsytt/static/hotel/photos/SUITE.jpg" alt="云台双卧套房" width="32%" />
</p>

## 快速启动

已验证环境：**PHP 8.0.30**（`pdo_mysql`、`bcmath`、`mbstring`、`openssl`）与 **MySQL 8.0**。仓库包含课程使用的 Yii 1.1.19 和前端静态资源，运行时无需 Composer、Node.js 或额外的教学数据库。下列命令从项目根目录执行，示例假定 `php` 已在 PATH 中。

### 1. 克隆并生成本地配置

```powershell
git clone https://github.com/Polaris-RY/HOMING.git
cd HOMING
php hsytt/database/configure.php
```

打开生成的 `hsytt/include/hotel_config.php`，在 `db` 中填写本机 MySQL 的 `host`、`port`、`username`、`password`。首次建库需具备建库、建表和修改表结构权限。配置脚本自动生成两把独立随机密钥，已有配置会原样保留。迁移已有数据库时需沿用与原库配套的本地密钥。

### 2. 初始化并启动

```powershell
php hsytt/database/init_db.php --env=dev --opening --previous-day
php -S 127.0.0.1:8080 -t hsytt hsytt/database/serve.php
```

首次开店会建立 `hotel_management` 的 21 张表，导入 **5 种房型、17 间空净房、6 名员工、4 个宾客账号和 3 名会员**。初始订单和账单为空。`--previous-day` 从前一天开始营业，方便现场演示一次夜审；需要今天开店时去掉该参数。已有业务库升级使用 `php hsytt/database/migrate.php`。

### 3. 登录体验

打开首次导入输出的 **`Local logins:`** 文件查看每个账号的随机初始密码。Windows 下位于 `%LOCALAPPDATA%`，其他环境通常在 `$HOME` 下。密码文件不要放进项目。

| 入口 | 示例账号 |
| --- | --- |
| [宾客在线预订](http://127.0.0.1:8080/hotel.php?r=hotelPortal/index) | `linzhou`（金卡）、`suyue`（银卡）、`chenmo`（普通会员）、`annan`（非会员） |
| [员工工作台](http://127.0.0.1:8080/hotel.php?r=hotelAuth/login) | `front`（前台）、`house`（客房部）、`manager`（经理）、`admin`（管理员） |

**推荐演示**：用 `linzhou` 订标准双床和观海大床各一间一晚。前台分配 301、401，登记押金 500 元、餐费 80 元。经理夜审后日报为 780 元；退房时金卡仅房费九折，实付 710 元，补收 210 元。客房部清扫后两间房恢复空净，客户可以查看住宿纪念卡。[完整步骤与虚构入住资料 →](hsytt/database/README.md)

## 实现要点

- **房型库存与物理房态分开**：预订阶段按 `[入住日, 离店日)` 逐晚判断房型余量，到店再选择全程可用的具体房号。团队订单和换房、续住共用住宿分段。
- **费用与资金分开**：房费、餐饮、冲销、会员优惠计入费用；押金、补收和退款计入资金流水。结账重算并核对差额，日报保留夜审时的快照。
- **从初见到再来**：按核验过的住客档案提供分房建议，生日礼遇进入工单。离店后依据已结账单展示积分和纪念卡，遗留物品通过原清扫单追溯订单。
- **业务边界**：单酒店课程项目，前台登记已确认的线下收付，团队整单结账，通知在站内送达。PHP 内置服务器用于本地开发和演示。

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
└── framework/                    课程使用的 Yii 1.1.19
项目协作/                          设计、字段、流程图与验收材料
```

## 文档和测试

- [配置、建库、开业名册与完整演示](hsytt/database/README.md)
- [开发协作与测试命令](CONTRIBUTING.md) · [测试方案](项目协作/测试方案.md) · [验收执行表](项目协作/验收执行表.csv)
- [接口、状态流转与 290 个字段](项目协作/酒店系统业务数据流与数据库字段.md) · [12 张 Mermaid 设计图](项目协作/归庭设计图底稿.md)
- [课程交付与分工](项目协作/README.md) · [照片规格](hsytt/static/hotel/photos/README.md)

第三方框架使用 [Yii 1.1.19 的 BSD 许可](hsytt/framework/LICENSE)，框架内其他依赖的声明保留在对应目录中。
