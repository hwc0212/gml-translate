# local.20 复现说明

仅限一次性内网容器、独立空数据库和合成数据。禁用外网、生产邮件和真实翻译接口。数据库全套测试会执行重建、升级、卸载等操作。不得对真实站点运行。验收 ZIP 不用于安装。

解压[验收证据包](GML-local.20-premerge-review.zip)取得 fixtures 目录、两份补丁、记录原件和包内校验清单。

## 基线

使用 [提交清单](evidence/commits.json) 的两个候选提交，或在两个原始基线上分别应用对应 diff。单独应用 diff 可以校验文件内容，不会生成相同提交号。最终插件安装包单独提供。[已验版本清单](evidence/versions.json) 记录所有包的 SHA-256。

- Core 挂载为 `/harness/review/gml-translation-core`，产品源码为 `/harness/review/gml-translate`。Core 的 `tests/database/wp-config.php` 仅用于可抛弃的 WordPress 安装。借助测试专用环境变量设置 GML_DATABASE_TESTS=1、GML_TEST_WP_ROOT、GML_TEST_CORE_DIR、GML_TEST_PRODUCT_DIR、临时数据库参数。表前缀 test_，库名前缀 gml_regression。用 setup.php 初始化新库。不得携带真实账户或密钥。
- 使用 WordPress 7.2、MariaDB 10.6.28、PHP 8.3.33，内部网络无发布端口。除同一条升级与对照用例外，各套件单独建库。每次切换安装包均用新 PHP 进程指向对应 ZIP 解压出的 gml-translate 目录，避免进程内类定义残留。生产覆盖安装、文件替换、OPcache 更新窗口未模拟。
- 完整套件使用产品源码和锁定的 Core 源码。先在产品运行 `php bin/translation-core.php verify`，再运行 Core 的 `bash tests/database/run.sh`，核对退出码、WordPress 启动标志和必跑计数。另建状态专项库，WP_HOME 使用测试域名，运行产品的 `bash tests/database/run-state-clarity.sh`。产品集成逐项运行 tests/integration 下的 PHP，两个源码树做 PHP 语法检查，前端 JS 用 node --check。

## 版本对照和故障注入

1. `fixtures/auditcases.php` 为 Core 的 retry-concurrency.php，仅改变测试 bootstrap 的引入路径。用同一种数据库环境分别加载 local.19 与 local.20 安装包，保留以 PASS、FAIL 和 OBS 开头的逐项输出。两次使用相同隔离库，夹具用新 UUID、清理本次队列和译文行并恢复配置。最终 ZIP 另在独立新库验证。
2. 模拟提供商函数内分别插入人工编辑、目标停用、替换任务、抛出异常和请求到期。通过测试环境的 WordPress query 钩子只对指定 SQL 注入失败。设置遗留 generating 来模拟工作器中断。这些是受控的状态构造。正常并发另用独立 PHP 进程测试。
3. local.17 与 local.18 对照只运行显式请求段。保留当时的 `fixtures/old-control.php`。`fixtures/pause.php` 用于 local.19 的暂停对照。`fixtures/invalid.php` 是开发过程中的损坏数据专项。三个早期脚本的 bootstrap 为 `/work/gml-translation-core/tests/database/bootstrap.php`，与最终目录下同一文件一致。两版对照均保留故意触发的失败汇总。相关结果不参与最终包通过计数。
4. 最终插件 ZIP 的九项专项在新库按 [focused.json](evidence/focused.json) 顺序运行 Core tests/database 中对应 PHP 文件，GML_TEST_PRODUCT_DIR 指向解压目录。每项必须出现真实 WordPress 启动标志，退出码为 0，且没有 PHP Warning 或 Fatal。

## 升级和并发

- `fixtures/auditupgrade.php` 使用 gml_regression_sample191226_upgrade3。local.17 运行 seed，local.19 运行 resume，local.20 运行 view。以 owner-recover 启动第一进程，待 /tmp/audit-owner-recover-lock 出现后另开进程运行 competitor，然后创建 /tmp/audit-owner-recover-release 放行第一进程。接着运行 cron、select、view。以 owner-resume 替换 owner-recover 重复竞争，最后运行两次 cron。使用全新的临时目录，检查 [barrier.json](evidence/barrier.json)。两次 view 产生的 UI 片段已移除隐藏输入值。
- `fixtures/auditvalid.php` 使用 gml_regression_sample191226_valid3。local.19 运行 prepare，local.20 运行 verify，核对正常样本、停用、外站、删除目标、读库失败、调度期间替换样本和恢复后的单次模拟调用。
- `fixtures/cross3.php` 使用 gml_regression_sample191226_cross3。加载最终 ZIP，直接在 CLI 执行。模拟提供商内以 proc_open 启动另一个 PHP 进程，模拟其他管理员在请求期间处理同一条目。HTTP 拦截计数为零，逐目标核对实际存储值。
- `fixtures/browser.cjs` 使用本机 Chrome 和 Node Playwright。将隔离 WordPress 自带 common.min.css、forms.min.css、buttons.min.css 依次拼入临时 wp.css，放在含 UI 片段的 evidence 目录。如要重放，请自备测试站样式。以产品目录与 evidence 为参数，运行 `node browser.cjs PRODUCT_DIR EVIDENCE_DIR`。浏览器拦截所有页面请求并使用本地页面。截图只证明按钮与提示呈现，实际提交另由 PHP 处理器测试。

## 核对交付

在证据包解压目录运行 `sha256sum -c EVIDENCE-SHA256SUMS`。将单独提供的安装包放到同一目录后运行 `sha256sum -c SHA256SUMS`。旧版失败记录保留在对照文件内，最终版输出单列。损坏请求专项的两条旧包 PASS 与两条中间提交 FAIL 均单列。最终包在 auditcases.php 与仓库脚本中直接包含对应检查。
