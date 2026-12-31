# local.19 复现说明

2026-12-26。仅可在可抛弃的内网隔离测试库运行。数据库套件包含清理、重建和卸载测试。不要将证据 ZIP 作为插件安装。

## 基线和输入

- 见 [PR 记录](evidence/pr.json)、[结束时的再次比对](evidence/remote-recheck.json)、[本地提交](evidence/commits.json) 和 [最终 ZIP 校验](evidence/package.json)。两份 Git diff 是分别相对复审时两个 PR 的 local.18 与 0.9.49 头部的增量。使用提交清单中的候选版本。复现夹具在验收证据 ZIP 的 fixtures 目录。单独应用补丁只能重建文件内容，无法生成同一 Git 提交对象。
- 在测试主机隔离网络中准备 WordPress 7.2、PHP 8.3.33、MariaDB 10.6.28。使用 Core 的 tests/database/wp-config.php、setup.php 和 bootstrap.php。测试专用库名前缀为 gml_regression，表前缀 test_。配置 GML_DATABASE_TESTS=1、GML_TEST_WP_ROOT、GML_TEST_PRODUCT_DIR、GML_TEST_CORE_DIR 和临时数据库参数。外网、真实邮件、生产数据、付费接口均不可用。不要复用真实密钥。
- 版本对照使用独立解压目录。local.17 安装包 SHA-256 为 5127d7bc82911051014ae7aed6ab4fd832d5b0630f81c63afc1eaeef5dc10fa3。local.18 为 b6bff29030563d5e4d238b8152a84bd910a66de27699d3d3552f0b1684ca8561。前两版来自产品仓库各自的 docs/candidates 目录。local.19 安装包单独交付。
- 以下夹具的 Core 挂载点为 /work/gml-translation-core。指定的数据库名是夹具安全保护的一部分。每一条路径使用全新库，只有同一条升级路径中的步骤共用一个库。每一步在新的 PHP CLI 进程指定相应版本解压后的 GML_TEST_PRODUCT_DIR，避免类定义或 PHP 进程缓存串版。这覆盖插件加载后对已有表和选项的兼容性，未模拟主机覆盖安装的文件替换窗口。

## 样本与并发

1. fixtures/upgrade.php 使用 gml_regression_sample181226_upgrade 加数字后缀。先在 local.17 运行 seed，再在 local.18 运行 resume。对比 [旧路径](evidence/old.json)。也可从 seed 后直接切到 local.19，按 resume、restore、cron、select、current 的顺序检查 [直接升级](evidence/direct.json)。
2. 同库经 local.18 恢复失败后，切至 local.19 运行 view、resume。启动 owner-recover，等待 /tmp/owner-recover-lock 出现，用另一个 PHP 进程运行 competitor，再创建 /tmp/owner-recover-release 释放屏障。等待原进程退出，运行 cron、select、view。以 owner-resume 重复竞争，最后运行两次 cron。每次仅使用新的临时文件系统，最长等待 22 秒。查看 [交错顺序和状态](evidence/barrier.json)。view 会把去除隐藏字段值的通知片段写到可写临时目录 /evidence。
3. fixtures/valid-upgrade.php 使用 gml_regression_sample181226_valid。local.18 运行 prepare，local.19 运行 verify。[结果](evidence/valid.txt) 涵盖旧有正常样本、目标停用、改外部站点、删除目标、选项查询错误及调度期间替换。
4. fixtures/reference.php、expire.php、paused.php 用于逐项验证编号、显式请求过期和暂停隔离。每版数据库使用 gml_regression_sample181226_mixed 加 17、18、19 之一。顺序为 reference、expire、paused、expire。第一轮 expire 没有其他待处理项，第二轮同时存在普通工作。目标项调用必须按素材单独计数。模拟 HTTP 拦截计数会递增，网络外发仍为零。旧对照故意保留失败断言。
5. 最终 ZIP 的 17 项脚本名和结果见 [专项结果](evidence/focused.json)。在 Core tests/database 目录按列表运行各 PHP 文件，产品测试夹具目录指向产品仓库 tests。cross-resource-cache-redirect.php 无参数时为 valid，其他迁移场景在完整套件运行。CSS 额外使用 fixtures/cssload.php 在 gml_regression_sample181226_cssload 库 prepare，执行 css-registration.php，再用 after 检查范围。原始对照使用 PR 基线的 css-registration.php。

## 其余测试

- 全量使用独立库和产品源码目录，执行 Core tests/database/run.sh。产品的 tests/database/prepare-state-clarity.php 和 run-state-clarity.sh 单独使用专属数据库。产品集成逐个运行 tests/integration 下的 PHP，PHP 语法逐文件检查，JS 使用 node --check。各套件存在覆盖重叠。
- 本机没有 Python Playwright 模块。fixtures/browser.cjs 使用 Node Playwright 和本机 Chrome，读取产品仓库 tests/browser 下原测试的页面脚本和导航期望，所有页面请求均由本地拦截。以产品目录、evidence 目录为两个参数。后台局部截图使用隔离站返回的两段 HTML，隐藏输入值已移除。重放截图需将测试站自带的 wp-admin/css/common.min.css、wp-admin/css/forms.min.css 和 wp-includes/css/buttons.min.css 依次合成临时 wp.css 放入 evidence 目录。这里不附带 WP 样式表。
