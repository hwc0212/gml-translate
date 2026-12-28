# 隔离复核说明

请先解压[证据 ZIP](GML-local.21-premerge-review.zip)。下文的夹具、diff 和输出路径均相对于证据包根目录。

仅使用全新可丢弃 WordPress，空库和内部网络，测试库名前缀为 `gml_regression`，表前缀 `test_`。按两个仓库的测试说明准备 `GML_DATABASE_TESTS=1`、`GML_TEST_WP_ROOT`、`GML_TEST_CORE_DIR`、`GML_TEST_PRODUCT_DIR` 和隔离数据库连接。测试使用合成文案、模拟提供商和临时账号。严禁指向生产库、外部服务或常用站点。所有 DB 脚本都可能改变或清空测试数据。

1. 分别从报告所列基线应用对应 diff，或用本地候选提交。核实 `translation-core.lock.json` 指向的真实 Core 提交。应用 diff 复现的文件树相同，并不会自动创建同一 Git 提交。用 `php bin/translation-core.php verify` 核对 vendor 和锁。源码完整时再用 `--source` 对照原始提交。
2. 全量数据库先执行 Core 下 `php tests/database/setup.php`，再运行 `bash tests/database/run.sh`。另库按产品 CI 的状态场景执行 `bash tests/database/run-state-clarity.sh`。状态套件包含本轮新增后台断言。完整试验保留脱敏结构化结果、总数和退出码。未打包原始 SQL、完整站点和连接配置。
3. 安装包专项将 `GML_TEST_PRODUCT_DIR` 指向解压的 `gml-translate`。按 [focused.json](evidence/focused.json) 依次运行 Core 的 `tests/database/<script>.php`。用不同空库分别指向 local.19、local.20、local.21 的解压版，重放 `dispatch-boundaries.php` 及产品 `tests/database/explicit-review.php`。两个旧版故意保留失败退出。日志中 `prior` 指 local.20，`older` 指 local.19。

4. 跨进程样本（`fixtures/finalupgrade.php`） 的进程顺序见 [barrier.json](evidence/barrier.json)。数据库使用夹具限定的测试库名，Core 挂载到容器 `/work/gml-translation-core`，截图素材写入临时 `/evidence`。先用 local.17 做 seed，local.20 执行 resume，local.21 查看并释放、重新选择和恢复。owner 进入指定等待点后让竞争进程先运行，然后触发测试屏障释放。屏障时序见 说明代码（`fixtures/steps.py.txt`），需由独立隔离调度器提供容器操作，不含 NAS 凭据或远程控制脚本。有效样本（`fixtures/finalvalid.php`） 先用 local.20 做 prepare，再用 local.21 做 verify。
5. 分别为 四语竞争（`fixtures/cross2.php`）、派发边界（`fixtures/processes.php`）、旧请求升级（`fixtures/mixed.php`） 建立限定的隔离库。CLI 子进程继承相同测试配置。派发边界的模拟类在提供商调用处调用现有预算保护，子进程通过正常 WordPress 或 GML 函数提交开关、代际和人工编辑。候选清理用数据库查询钩子控制交错。终态故障以不存在的测试表制造 SQL 错误，第二轮恢复正常存储。升级场景逐项新库，对 missing、human、ready、interrupted 分别运行旧包 seed、候选包 check。不要将这些夹具放在可公开的站点目录。
6. 浏览器检查（`fixtures/explicit-review.cjs`） 读取后台测试追加 fixture 参数得到的组件。实际操作使用离线 Chromium，本地 mock 只控制异步响应顺序。浏览器不连接 NAS 或实际站点。用于回放的 [测试输出](evidence/ajax-final.txt) 已对 URL 和 nonce 做替换。可在含 Playwright 的环境运行以下命令，按需设置 `CHROME_BIN` 并以本地 WordPress 管理 CSS 作为可选最后一个参数。

```sh
node fixtures/explicit-review.cjs evidence/ajax-final.txt /path/to/extracted/gml-translate/assets/js/page-workflow.js /tmp candidate
```

导航和图库回放（`fixtures/browser.cjs`） 读取源码目录的原有测试数据和脚本，用占位页面拦截所有导航。第二个参数为临时目录，放入证据中的两个 UI 片段和本地 WordPress 样式 `wp.css`。该样式及运行时依赖不随证据包分发。
