# local.18 验收证据使用说明

这里是脱敏摘要、可审阅 diff 和两个附加 CLI 测试夹具。WordPress 只安装另附的 gml-translate-2.11.2-rc.23-local.18.zip。不要把本证据包当作插件安装。

使用相同的隔离方案、无生产凭据的 WordPress 7.2、PHP 8.3.33 和 MariaDB 10.6.28。插件仓库和 Core 按 evidence/commits.json 的 before 分别准备，应用对应 diff 后核对 after 的文件内容。git apply 不会生成原始提交对象。已经有本地 after 提交时直接使用。Core 源码和产品 vendor 须一起核对。

## 回归顺序

1. 仅在可丢弃的隔离数据库使用 Core 自带 tests/database/wp-config.php、setup.php 和 bootstrap.php。设置 GML_DATABASE_TESTS=1、GML_TEST_WP_ROOT、GML_TEST_CORE_DIR、GML_TEST_PRODUCT_DIR 及临时数据库参数。测试前缀为 test_，库名以 gml_regression 开头。禁止连接生产，限制外网出站。完整 run.sh 会执行卸载用例，只能用于测试库。
2. 两个 ZIP 分别解压，GML_TEST_PRODUCT_DIR 指向各自解压后的 gml-translate。使用本次 Core tests/database 下的 worker-integrity.php、explicit-integrity.php、provider-budget.php、queue-budget.php、cache-worker-verification.php、cross-resource-cache-redirect.php。分别运行 PHP CLI。使用干净库避免某个旧版失败提前终止时污染其他场景。新包另跑 permanent-redirect.php。旧包仅记录预期反例，非线上操作。
3. 三版对照使用 fixtures/compare.php，分别在全新的 gml_regression_review171226_prior16、prior17、prior18 库使用对应解压版本。测试中 Core 挂载于 /work/gml-translation-core。比较 chosen_source、mock_calls 和 sample_count。预期见 evidence/compare.json。
4. 并发对照使用全新 gml_regression_review171226_barrier 库、local.18 解压版和独立的临时文件系统。依次运行 fixtures/barrier.php seed，再后台运行 owner。等待 /tmp/barrier-lock 出现后，用第二个 PHP 进程运行 competitor，再创建 /tmp/barrier-release 让 owner 继续。依次运行 paused、resume、late。等待点最多 30 秒，临时文件不可跨轮复用。owner 自身不执行 worker，记录里的 exit 是共享库中最近一轮工作器状态。
5. 全套数据库测试另开干净库，执行 Core tests/database/run.sh。产品按 tests/run-all.sh 的范围分别完成锁文件、语法和集成脚本核对。状态专项为产品 tests/database/prepare-state-clarity.php 和 run-state-clarity.sh。断网 Chromium 用产品 tests/browser/navigation-links.py 和 gallery-links.py。

## 证据说明

- 业务数据只保存合成夹具的校验摘要。未打包原始页面、数据库、私有配置、日志或任何生产凭据。
- matrix.json 的 issues 唯一记录用于保留不可读检测器的强制加载警告。real-routes.json 保留重复斜线最初按 200 检查的两项偏差及英法复核结果。其余 HTTP 预期见报告。
- end.json 的 required 为主脚本逐场景计数。markers 包含子进程加载记录。pass_lines 为 PASS 日志数，三者口径不同。各专项测试与完整套件重叠，不能相加为独立场景数。
