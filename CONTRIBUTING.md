# 归庭开发与测试

先按[快速启动](README.md#快速启动)生成本机配置。以下命令均从仓库根目录运行。测试需要 PHP、MySQL 8 和 Python 3，Python 脚本仅使用标准库。

## 从哪里开始修改

| 改动 | 代码位置 | 一起核对 |
| --- | --- | --- |
| 页面与交互 | `hsytt/admin/views/`、`hsytt/static/hotel/` | 宾客与员工的桌面、手机布局；[照片命名](hsytt/static/hotel/photos/README.md) |
| 角色及接口 | `admin/components/HotelWebApplication.php`、`admin/controllers/`、`admin/services/hotel/HotelAuth.php`（均在 `hsytt/` 内） | 请求方法、CSRF、员工岗位、客户订单归属 |
| 库存与住宿 | `ReservationService`、`RoomTypeInventoryService`、`RoomAssignmentService`、`StayService` | 最后一间、跨日期、多人入住、失败回滚 |
| 账务和夜审 | `BillingService`、`PaymentService`、`NightAuditService`、`CheckoutService` | 金额、重复提交、跨日快照、优惠与退款 |
| 数据库结构 | `hsytt/database/schema/`、`migrate.php`、模型 | 增量脚本可重跑；同步测试库重置逻辑、开店检查、字段字典和 ER 图 |

建议按功能开分支。提交前查看 `git status` 与 `git diff --cached`，只暂存本次修改。提交说明写清改了什么，合并说明附操作步骤、实测结果及相关验收编号。当前工作区的 `.gitignore` 按酒店模块收录；新增目录时可先用 `git check-ignore -v 路径` 核对。

## 配置与数据集

`hsytt/include/hotel_runtime_config.php` 对 Web 与 CLI 统一应用环境变量。`HOTEL_ENV` 默认为 `dev`；`HOTEL_DB_HOST`、`HOTEL_DB_PORT`、`HOTEL_DB_USER`、`HOTEL_DB_PASS` 可覆盖本地连接。密钥使用 `HOTEL_CRYPTO_KEY`、`HOTEL_HMAC_KEY` 或由 `configure.php` 生成。保管与数据库配套的密钥，不把配置、登录清单或数据库导出放入 Git。

| 数据库 | 用途 | 数据来源 |
| --- | --- | --- |
| `hotel_management` | 开发、演示，保留业务记录 | `--opening` 开业名册 |
| `hotel_management_test` | 独立可重置回归库 | `--env=test --reset` 使用 F01 |

## 执行回归（PowerShell）

**`--reset` 会清空独立测试库中的酒店数据。** 先确认数据库连接和团队测试安排。使用新的终端，避免切换环境影响演示服务。若 PHP 未加入 PATH，把 `$php` 改为本机 `php.exe` 的完整路径。

```powershell
$php = (Get-Command php).Source
$env:HOTEL_ENV = 'test'
& $php hsytt/database/tests/unit_tests.php

# 旧流程使用固定日期 2027-01-10；测试配置的 initial_business_date 应保持此默认值。
& $php hsytt/database/init_db.php --env=test --reset
& $php hsytt/database/tests/integration_tests.php

# 恢复独立初态，再验证双入口、迁移与并发。
& $php hsytt/database/init_db.php --env=test --reset
& $php hsytt/database/tests/two_portals_tests.php
& $php hsytt/database/tests/migration_tests.php
python hsytt/database/tests/concurrency_tests.py $php
```

### HTTP 检查

保留双入口脚本生成的订单。另开一个终端，使用同一份数据库配置和同一个测试库启动服务：

```powershell
$env:HOTEL_ENV = 'test'
php -S 127.0.0.1:18089 -t hsytt hsytt/database/serve.php
```

在原测试终端中，用一次性测试密码准备 F01 账号再运行 HTTP 脚本：

```powershell
$env:HOTEL_HTTP_TEST_PASSWORD = [guid]::NewGuid().ToString('N')
& $php hsytt/database/tests/setup_http_fixtures.php
python hsytt/database/tests/http_tests.py http://127.0.0.1:18089/hotel.php
```

关闭两个测试终端结束该次测试。`setup_http_fixtures.php` 仅修改独立测试库的测试账号。不要将脚本输出中的检查项数直接当成[72 条验收场景](项目协作/验收执行表.csv)的通过数。

### 更新字段字典

在测试库应用全部迁移后，运行 `php hsytt/database/tests/export_schema.php`，再运行 `python hsytt/database/generate_dictionary.py`。前者仅导出表结构到本地运行目录，后者重建[主文档](项目协作/酒店系统业务数据流与数据库字段.md)中标记的字段字典。新增表或字段时先更新生成器的名称、排序和含义，再复核差异。
