# GML Translate PR #3 与 Core PR #1 合并前复审

2026-12-28 · PN51 · NAS 隔离 WordPress 7.2、PHP 8.3.33、MariaDB 10.6.28 · 推送前验收记录

> 此报告记录 local.21 推送之前的审查与隔离验证。下文 local.20 的运行结果只作基线。最新 CI 请查看 [产品 PR #3](https://github.com/hwc0212/gml-translate/pull/3) 和 [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1)。[原始报告及完整证据](GML-local.21-premerge-review.zip)

## 合并判断

**远端 local.20 建议暂缓合并。** 在同一测试框架下，local.19 和 local.20 安装包各自有 7 条新断言失败，另有后台延后操作及未保存草稿问题。对照证据支持这些缺口在 local.19 已存在。未找到可归因为 local.20 首次引入的阻断回归。不能据此承诺两个 PR 其余改动没有缺陷，也不能推断生产曾重复计费或丢失人工译文。

**本地 local.21 可进入双仓复核和候选 CI。** 下列可复现问题在本轮环境已通过修复后验证。隔离审查结束时两个 PR 仍指向旧提交。隔离验收未操作生产站、生产队列或真实模型。

| 核对项 | 推送前的 GitHub 基线 | 本地修复提交 |
|---|---|---|
| [GML Translate PR #3](https://github.com/hwc0212/gml-translate/pull/3) | `8fe1ba1` · 2.11.2-rc.23-local.20 | `a07207c3f853a76258049fe79e7ce374c92cb24c` · 2.11.2-rc.23-local.21 |
| [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1) | `a75f577` · 0.9.51 | `240e983373a646196a8e91c80a5b2c38ea92bc7c` · 0.9.52 |

两个 PR 的目标分支均为 `codex/upgrade-lock-hotfix`。复核了基线、累积变更范围、local.19 至 local.20 的运行时代码与新增测试，深查样本、队列、保存及后台操作链。累积 PR 包含历次交付文档和二进制档案，没有逐行人工复查全部历史文件。[远端运行记录](evidence/ci-baseline.json) 中 local.20 的 [push](https://github.com/hwc0212/gml-translate/actions/runs/52216573400) 和 [PR](https://github.com/hwc0212/gml-translate/actions/runs/52216578443) 各 3 个作业通过，覆盖 PHP 7.4、8.3、数据库。Core 该提交未查到独立的同类运行。此结果仅适用于表中推送前的基线。

## 已复现问题和改动

| 影响 | 旧版证据 | local.21 的行为和位置 |
|---|---|---|
| 高 · 过期结果 | 提供商模拟往返期间，全局清单代际在另一连接前进，当前 PHP 仍读到旧选项。原来缺译时写入自动译文，已有人工译文时留下旧候选 | Core `class-manual-translation.php::snapshot` 从数据库核实当前代际，写事务中加锁。两类旧结果都拒绝。原人工译文不变 |
| 高 · 多余派发 | 已领取任务但尚未真正派发时保存人工结果，旧版仍发 1 次。首轮映射失败前保存，回退仍发第 2 次 | Core `class-translation-queue-processor.php::worker_request_guard` 在每次提供商预算预留前复核显式请求快照。新包分别为 0 次和 1 次。已发出的外部请求无法撤回 |
| 高 · 终态写失败后重发 | 模拟受保护术语拒绝后，错误状态写入失败，再运行会发第 2 次并保存模拟译文 | `fail_or_retry_item` 按派发实例有条件终止。再次注入终止写失败后，保留原派发状态，由后继租约持有者转人工复核。两次运行只有 1 次模拟调用，未落译文。未对普通重试实行全局禁用 |
| 高 · 人工草稿 | 旧轮询只核对行 ID，回包会覆盖正在编辑的内容。旧脚本在离线 Chrome 中复现，未触发人工保存 | `class-page-workflow-admin.php::action` 与 `page-workflow.js` 关联请求 ID、行、快照和当前候选。候选单列，非空编辑框替换需要确认，填入后仍须另行保存。有草稿时不自动刷新。失效的旧请求拒绝取回候选 |
| 中 · 新候选被旧清理移除 | 人工保存提交后、旧候选删除前模拟后继候选及待审标记写入，旧清理会误删 | `save_manual` 比较原选项值再清理，`resolve_asset_failures` 在待审候选还存在时保留其标记。该窗口按 SQL 钩子控制顺序测试 |
| 中 · 恢复时策略变更 | 安排事件的过程中关闭 AI，恢复操作仍可能解除原暂停。本用例只证明开关变化 | Core `sample_options_current` 与 `class-translation-controls.php` 锁定复查开关、引擎与关联配置，排程后再次判定可用性。策略变化时保留暂停。已排的 cron 仍须通过工作器检查 |
| 中 · 操作互相干扰 | 显式请求受理后立即点 Defer，旧版可把对应队列行改回失败 | 持有租约时从存储核实当前请求，同一活动行或读取失败时拒绝延后。旧标签页无法匹配新协议时先复制草稿再刷新 |

[local.19 旧包](evidence/older-base.txt) · [local.20 旧包](evidence/prior-base.txt) · [新包同组断言](evidence/zip-dispatch-boundaries.txt) · [旧包跨进程](evidence/processes-20.txt) · [新包跨进程](evidence/processes-21.txt) · [旧版后台](evidence/ajax-prior.txt) · [浏览器旧版](evidence/review-baseline.json)。旧包日志末尾的异常来自回归脚本汇总断言，不能视为生产 PHP 致命错误。7 条失败包含同一代际问题的两种结果，多个套件有重叠。

## 验收范围

- [完整 Core 数据库回归](evidence/final.json)使用产品和 Core 源码，要求的 281 个场景全部跑完，退出码 0，3184 行 PASS，另有结构化检查，统计口径不能相加。PHP Warning 和 Fatal 均为 0。总耗时约 1001 秒，NAS 使用 1800 秒上限，GitHub 的 300 秒上限仍需候选 CI 实证。[分组](evidence/final-detail.json) 另列结构化场景。数据库全套启动后补入后台样式、语言包及测试接入，运行时 PHP 和工作流 JS 未再调整。独立的最终 ZIP 与状态套件验证了最终交付内容。
- [隔离与数据库日志](evidence/environment.json) 记录了内部网络、无端口映射及 14 条数据库错误。8 条来自审核写入失败触发器，5 条来自故障注入查询。另 1 条来自既有测试 `worker-recovery.php:72` 在遗留表结构下再次删除不存在的 `queue_hash_lang` 索引。后续重复历史行、单次恢复和独立 ZIP 用例通过。保留这条夹具噪声，未据此修改生产索引或宣称全程零数据库报错。
- [产品检查](evidence/product.json) 覆盖 40 个集成脚本，按退出码核验，两个仓库隔离检出范围内 337 个 PHP 文件语法通过。[状态检查](evidence/statefinal.json) 12 个状态场景及 3 个附加场景通过。包含延迟、失败恢复、正文变更、后台快照并发、解析器排除、候选审核。
- [最终 ZIP 定向回归](evidence/focused.json) 10 组共 356 条通过。含 82 条重试并发、30 条历史兼容、46 条显式完整性、37 条工作器完整性、22 条样本恢复、5 条调度、24 条队列范围、34 条故障恢复、39 条工作流、37 条新增边界检查。另用独立 PHP 进程执行开关、真实清单失效和人工保存，并注入连续两次写错误，新包 40 条通过。
- [四语交错](evidence/cross.txt) 30 条通过。AI 开关开启，普通队列暂停，显式任务获准执行。法语从空值保存人工译文，西语更新原人工译文，德语在途停用目标，俄语保留既有人工结果并单列候选。四次并发竞争均被拒绝，每种语言仅一次模拟派发。法、西、德的请求终态为 failed 符合预期。不同语言逐一执行，每项与第二个进程交错。
- [后台 AJAX](evidence/ajax-final.txt) 19 条通过，使用真实 WordPress 处理函数与模拟派发。浏览器验证使用该组件脱敏输出和最终 ZIP 脚本，拦截请求控制返回顺序。[9 项前端检查](evidence/review-candidate.json) 通过，[导航链接 2164 项、图库链接 20 项及两种样本按钮](evidence/browser.json) 通过。截图属于离线回放，未在浏览器中串联真实公网 AJAX。
- [跨包升级](evidence/mixed.txt) 4 种实际旧记录、51 条断言通过。local.20 已受理的缺译请求由 local.21 模拟生成一次，原有人工译文的请求只生成待审候选。已生成候选的旧任务刷新后仍可审核。旧版处于 generating 的未知结果转入 manual_interrupted，未自动重发。

## 旧样本怎么恢复

1. 先核实当前源语言、站内启用的目标语言、样本 ID、未完成行及队列暂停状态。旧标签页的确认值不可沿用。有效的暂停样本经授权后才点 **Resume Sample**。
2. [跨版本实测](evidence/barrier.json) 中，local.17 的队列同时含法语和英语源，实际选入旧样本的仅是法语源 1 行。当前源语为英语，local.20 正确拒绝恢复，local.21 仍显示受阻。只有决定放弃整批旧选择时才用 **Release blocked sample without AI**。它把该样本全部未完成行退回 Failed，含其中仍有效的行，保留完成行和译文。释放不启动 AI 或普通队列。
3. 如需再译，另行核准范围并重新选择。实测释放和恢复时竞争进程均返回 `sample_busy`。重新选定英语到意大利语后才出现一次模拟调用，下一轮没有重放。[有效 local.20 样本](evidence/valid.txt) 升级保留暂停，停用、外部及移除的目标语言均不能恢复。
4. 遇到登记损坏、缺行、超过上限、请求状态不可读或派发结果不明，保留现场并复核。过期的重叠请求走已有事务处理。不要删除标记、手调队列表或用全站重试替代确认。

[受阻界面](evidence/sample-blocked.png) · [允许恢复界面](evidence/sample-ready.png) · [草稿和候选分开显示](evidence/review.png)

## 包、兼容性和剩余风险

- 安装包为 `gml-translate-2.11.2-rc.23-local.21.zip`，SHA-256 为 `90aa171ab6268957b6b9563175ee7cbe38091bb2723193b667d99c8d83037c7c`。从本地提交归档后通过项目脚本构建。[安装包复核](evidence/installer.json) 和 [提交映射](evidence/commits.json) 记录了 CRC、101 个文件与产品源码逐字匹配、[锁定](evidence/core-lock.json)的 53 个 Core 文件与原仓一致。两个 Git diff 均从远端审查头生成，包含语言包二进制差异。证据 ZIP 不能作插件安装。
- 无新增表、全站迁移、并行队列或索引门槛变更。新增请求标识保存在既有选项里。额外数据库开销主要来自显式派发前的资源引用和译文核对、轮询完成时的候选核对，以及样本事务中的配置行锁。对于共享引用很多的站点，仍要测锁等待、查询成本、长请求和缓存一致性。
- 保护发生在派发前和写入时。最后一次检查与真正发出请求仍存在时间间隔，已发请求不能撤回，提供商是否收到或收费需独立核对。普通后台暂停与显式单条授权保持原有区分。储存失败时可能需要人工复核。若清理未能提交，会保留候选记录，后台仅展示与当前快照匹配的候选。升级前打开的旧管理页应保存或复制草稿后再刷新，旧轮询无法取得新的候选。
- 未验收真实模型和账单、生产历史队列、并发峰值、多节点持久对象缓存、外层缓存和真实 WP-Cron。未复核生产站历史故障、特定分类或页面、匿名缓存全部出队、真实邮件及询盘。未把模拟结果外推至生产。本轮 NAS 隔离环境未重跑 PHP 7.4、WordPress 7.1 或其他数据库版本。
- 合并前检查两仓新提交、CI 及干净检出打包。另获授权后在预发布环境复测持久缓存、停用与恢复、旧标签页和保留中的真实形态样本。保留队列、候选、译文、配置及数据库一致性备份。需要回退时先隔离在途任务、核实实际提供商结果，整包回退与锁对应的版本，保留新增人工译文，避免重放已派发的请求。local.20 仍有上表风险，未做生产回滚。

[复核步骤](REPLAY.md) · [产品 diff](https://github.com/hwc0212/gml-translate/compare/8fe1ba1e28d26cdad93f373a6146aa41588cf879...a07207c3f853a76258049fe79e7ce374c92cb24c) · [Core diff](https://github.com/hwc0212/gml-translation-core/compare/a75f577b9f418641557d6230a841e1dd0f8da7c6...240e983373a646196a8e91c80a5b2c38ea92bc7c)
