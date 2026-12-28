# GML Translate PR #3 与 Core PR #1 合并前复审

2026-12-27 · GitHub local.19 / 0.9.50 → 本地候选 2.11.2-rc.23-local.20 / 0.9.51

**结论为暂缓合并远端 local.19。** 旧确认能作用于后来登记的同 ID 样本，过期请求在暂停环境下可能阻塞释放。显式请求还有错误派发、迟到结果落库和部分提交风险。已在本地修复下列复现路径。未看到人工译文在本轮并发测试中被覆盖。新候选仍需独立审查、远端 CI 和站点验收。

> 本报告保留推送前的审查口径。下述远端检查记录属于 local.19。local.20 的独立结果见 [PR #3 检查](https://github.com/hwc0212/gml-translate/pull/3/checks)。两份增量 diff、原始验收记录和测试夹具见[验收证据包](GML-local.20-premerge-review.zip)。

## 审查基线和范围

| 仓库 | 审查的远端头部 | 本地最终头部 | 本次差异 |
|---|---|---|---|
| [GML Translate #3](https://github.com/hwc0212/gml-translate/pull/3) | `d2be0e59f92f`，local.19 | `b7f2f294610e`，local.20 | [产品 diff](https://github.com/hwc0212/gml-translate/compare/d2be0e59f92f670ea5ac8e91d99dfd27780c3b00...b7f2f294610e2f715ebd104f8a5bc9b70a4115a4)，9 个文件 |
| [Core #1](https://github.com/hwc0212/gml-translation-core/pull/1) | `58fa769dfffd`，0.9.50 | `a75f577b9f41`，0.9.51 | [Core diff](https://github.com/hwc0212/gml-translation-core/compare/58fa769dfffde993c6f6fd7ae2adac78372b8405...a75f577b9f418641557d6230a841e1dd0f8da7c6)，7 个文件 |

两个 PR 目标都是 `codex/upgrade-lock-hotfix`。核对了[远端基线](evidence/pr-start.json)、[复查记录](evidence/pr-end.json)、[本地提交](evidence/commits.json)和锁文件。审查时未见未解决的行内讨论，也未见正式批准。旧头部的产品 [push](https://github.com/hwc0212/gml-translate/actions/runs/51915803968) 和 [PR](https://github.com/hwc0212/gml-translate/actions/runs/51915810976) 检查通过，Core 该提交未查到独立工作流。**这些远端结果只覆盖 local.19**。未推送、未改 PR、未合并、未部署。

复核了两份累计差异的代码范围，并沿队列入口、样本确认、租约、显式请求、翻译记忆、人工保护及就绪失效链路重点检查 local.19 变动。路由、缓存、分类、安装升级和卸载主要由回归套件覆盖。没有逐字审查 855 + 90 个历史变动文件中的所有旧文档与二进制材料。

## 阻断问题与修改依据

**同一夹具对照**见 [local.19](evidence/comparable-prior.txt) 和 [最终 local.20](evidence/comparable-candidate.txt)。旧包记录 64 条 PASS、17 条 FAIL，最终包 82 条 PASS 且无失败。最后的汇总断言仅在所有检查通过时计为一条 PASS。多种故障可命中同一问题。旧包结尾的异常来自测试故意汇总失败，不代表生产 PHP 崩溃。

### 高影响 · 旧确认可跨批次生效

管理员登记并释放一个样本，再用相同队列 ID 登记新批次。此前的快照只包含 ID、行状态和部分配置，这些值可能完全相同。旧的 Resume 表单能解除新批次的暂停，旧的 Release 表单也能取消新批次。Pause 原先忽略表单里的快照，也能停错批次。

- Core `class-translation-queue-scope.php` 第 54、75、114 行 的 `sample_options_current()` 和 `sample_status()` 复用登记选项的数据库行 ID。删除后重新登记，即使队列 ID 及时间戳相同，旧确认也失效。
- `class-translation-controls.php` 第 77、170 行的 `change_sample()` 保留权限、nonce、租约和事务内重读。暂停单独核对登记身份，通过条件写入阻挡校验后被替换的批次，同一批次进度变化或工作器持锁时仍可暂停。产品 `admin/class-admin-settings.php` 第 1230 行的 `render_translations_tab()` 传递对应确认值。暂停不能撤回已经发出的请求。
- [旧包暂停对照](evidence/pause-control.txt) 与 [双进程验收](evidence/barrier.json) 可复核。竞争者得到 `sample_busy`，没有额外选中记录，原进程结束后只派发了一次获准的模拟请求。

### 中高影响 · 已过期请求仍挡住释放

全站队列暂停、旧样本失配、同一行留有已过期的 waiting 请求时，原释放逻辑只看状态名，可能一直提示忙。新逻辑在释放事务中按原值比对，只关闭与本批未完成行重叠且确已过期的请求。有效请求、不可读状态和存储冲突仍拒绝操作。提交失败时任务、行和标记一起回滚。释放后既有尝试数保持不变。

上述恢复和释放缺口与 local.19 的新增入口有关。暂停入口早已存在，未据此判为本版首发故障。

### 高影响 · 显式请求执行和回写缺乏一致的身份校验

- **调度和派发**。调度被拒绝时旧版仍可能报告 accepted。把派发状态写入故意阻断，旧包仍调用模拟接口并写入自动译文。现在先确认已有调度或调度成功，再受理任务。记录本次派发失败时不发请求，存储恢复后正常执行一次。
- **迟到响应**。模拟同一 ID 被后来请求接管，原方法仅按 ID 判断，可能将旧响应记入新任务。模拟旧调用抛错时还进入单条回退。修复后在返回、异常及单条回退前后比较完整请求和派发标识，旧任务无权修改后来的任务。此处为受控的状态替换，正常持锁时第二个管理员请求被拒绝。
- **结果写入**。从其他进程停用语言或在返回时修改配置，旧版仍可能保存自动结果或候选。新代码在事务内复查源语、本地目标及配置，缺译插入、任务状态和队列完成在同一事务提交。单独注入任务或队列写失败时未留下自动译文，后续轮次没有重复发送。已过期任务的终止记录也不会被通用重试分支再次改写。
- **中断恢复**。新工作器持有租约后发现遗留 generating，无法判断上次是否已送达提供商，改记 `manual_interrupted` 并要求复核。旧格式和带派发标识的格式均覆盖。此取舍可能让尚未发出的请求也需要人工复核。它无法保证真实外部接口只计费一次。

关键位置为 Core `class-manual-translation.php` 第 97、125、177、190、208 行的 `leased_request()`、`request()`、`transition()`、`pair_current()`、`accept_result()` 及 `class-translation-queue-processor.php` 第 159、222、712 行的 `dispatch_current()`、`process_slice()`、`save_translation_result()`。原有翻译记忆缺失写入与复核接口继续生效。

[local.17](evidence/control17.txt) 与 [local.18](evidence/control18.txt) 各自复现 12 条显式请求相关的失败断言。对照只运行这些旧版已有的显式请求路径，不含后来新增的样本恢复 UI。上述显式请求风险早于 local.19，本轮没有证据证明生产发生过重复扣费、译文覆盖或站点故障。

### 本轮开发中发现并排除的回归

当请求状态为 `generating`，但 ID 不是合法整数或过期时间损坏时，读取函数返回 `WP_Error`。中间版把错误对象当作有效请求，中断恢复可能按强制转换后的 ID 写入另一行。相同的`fixtures/invalid.php`在 [local.19](evidence/invalid-old19.txt) 通过，在 [local.20 的中间提交](evidence/invalid-intermediate.txt) 两次失败。最终 Core 的 `leased_request()` 优先返回读取错误，两个损坏状态均保留任务、队列状态和尝试次数。见 [最终脚本](evidence/zip-retry-concurrency.txt) 内两条 `unreadable generating metadata`。这是开发过程中的回归，未归为 local.19 缺陷。中间版本均未推送。请以本报告的安装包摘要为准。

## 人工译文与四语并发

[最终包双进程记录](evidence/cross-final.txt) 使用相同源文本，保持全站 AI 开启，普通队列暂停。主进程通过模拟提供商触发第二个 PHP 进程，后者使用真实 WordPress 和相同隔离数据库提交操作。每种语言都验证了另一个显式请求因租约占用被拒。

| 语言 | 并发动作 | 实际结果 |
|---|---|---|
| FR | 空译文先被人工补齐 | 保留人工内容，迟到结果拒绝 |
| ES | 原人工译文被另一个编辑者改写 | 保留新人工内容，未留下过时候选 |
| DE | 第二进程在响应前停用目标 | 迟到结果未写入，未生成候选 |
| RU | 现有人工译文保持原样 | 只生成独立候选，等待人工审核 |

四语共 4 次模拟调用，后续轮次没有重复发送。这里的 failed 表示旧的显式请求未获准写入，人工译文仍然存在。另有普通队列运行、人工预备、首次发布及解除保护的专用回归。没有改动源页面、索引门槛、路由规则或缓存策略。

## 验收与交付

隔离环境为授权 NAS 上的 WordPress 7.2、MariaDB 10.6.28、PHP 8.3.33，使用临时内部网络、合成资料、模拟提供商和测试 HTTP 拦截。站点未接入，真实模型出站为零。[本轮临时容器、网络和测试目录已回收](evidence/cleanup.json)。受理成功只说明可调度，不能保证 Cron 立即执行或上游一定成功。

| 范围 | 结果 |
|---|---|
| [GitHub 基线检查](evidence/ci-baseline.json) | 产品两组各 3 项成功，日志确认 Core 0.9.50。local.20 尚无 GitHub CI |
| [最终源码数据库套件](evidence/final.json) | 280/280 个必跑场景通过，退出码 0。318 个 WordPress 启动标记含子进程，3,147 条 PASS 输出。无 PHP Warning、Fatal 或失败断言 |
| [实际 ZIP 专项](evidence/focused.json) | 9 个脚本、319 条 PASS，含 82 条新增测试断言。另核对[正常旧样本升级](evidence/valid.txt)和[同库多进程记录](evidence/barrier.json) |
| [状态专项](evidence/statecheck.json) | 12 个状态场景加 2 个附加场景，含延迟、失败恢复、原文变更、后台快照竞争 |
| [集成与语法](evidence/product.json) | 40 个集成脚本通过，335 个 PHP 文件和 [4 个 JS 文件](evidence/javascript.txt)语法通过 |
| [浏览器夹具](evidence/browser.json) | Chrome 离线完成 2,164 个导航和 20 个图库检查，无页面脚本错误 |
| [安装包核验](evidence/package.json) | CRC 与读取权限通过，101 个文件逐一比对产品提交，和 local.19 文件清单相同，7 个文件内容变化。[53 个锁定文件](evidence/core-lock.json)与 Core 提交、产品 vendor 及 ZIP 的哈希相同 |

各套件存在重叠。早先针对中间提交的运行均不计入最终结论。补入暂停保护和损坏请求防护后，重新锁定两个本地提交并在新库运行最终源码套件。[隔离环境与同步记录](evidence/sync.json)覆盖 408 个受版本控制的源码、测试等文件，并比对了实际 ZIP 解压后的 101 个文件。该套件包含测试目录。单独列出的 ZIP 专项直接使用安装包解压目录。截图来自隔离 WordPress 生成的提示片段，去掉隐藏字段值后在 Chrome 上离线渲染，服务端处理器另测。

[逐组场景结果](evidence/final-detail.json)收录了首次发布、资源保护、跨资源跳转和分类等用例。全量输出中有受控的数据库错误日志，8 条来自事务测试触发器，5 条来自 SQL 失败注入。另有 1 条来自旧队列夹具，`upgrade.php` 已移除唯一索引，`worker-recovery.php` 再次尝试删除该索引。随后对同一资产的 7 条失败记录只发起一次模拟翻译，6 条历史错误保留，实际结果与[单独建库的专项](evidence/zip-worker-recovery.txt)一致。这条测试初始化日志不能用来判断生产缺索引。15 个编辑并发场景单独记录 accepted 和 target_preserved，不输出 checks 数组。没有把这些数据库记录计为 PHP Warning。

[受阻提示](evidence/sample-blocked.png) · [可恢复提示](evidence/sample-ready.png) · [复现步骤](REPLAY.md)

**仅用于测试的安装包**为 `gml-translate-2.11.2-rc.23-local.20.zip`。SHA-256 为 `30f83df0517acc31a9aae105459220fc96bde7380c37254f669f684d6151f3ac`。请勿安装验收证据 ZIP。两个增量 diff 均已对本地最终提交做反向应用检查。

## 历史样本处理与回滚

1. 获准更新后先刷新 GML → Translations 的旧标签页，核对源语、本地目标、剩余项和暂停状态。旧表单需重新取得当前确认值。升级不会自动释放旧样本。
2. 有效的暂停样本仅在确认范围并批准 AI 用量后选择 **Resume Sample**。变更过语言时，先核实变更意图。不要为放行旧样本随意更改全站设置。
3. 显示 **Limited retry blocked**，且决定放弃整批剩余任务时，才使用 **Release blocked sample without AI**。所有未完成项（含有效项）退回 Failed，保留已完成项、尝试数、既有错误及人工译文。释放本身不会启动 AI 或解除普通队列暂停，已运行的普通工作仍可能继续。重新按语言选取最多 25 条是单独授权的操作。
4. 租约占用、有效显式请求在途或快照变更时先等待并刷新。列表损坏、重复、超过 25 项、存储条件不足或提交结果不明时停止，只读比对任务、队列及译文。不要删除样本标记。遇到 `manual_interrupted` 时先核对实际译文及提供商记录。人工重新选取失败记录仍可能产生新用量，检查前不要重新发起。终止行的 attempts=3 是队列的重试上限标记，不能推导供应商实际收了三次费用。
5. 本轮无生产回滚动作。未来获准测试前保留数据库一致性备份、插件、队列、样本、请求、候选、译文与配置。回退时优先核对在途任务，不得让旧工作器接手结果未知的 generating 请求。回退 ZIP 不能撤销已释放样本或外部请求，也不应覆盖其他人的新人工译文。

## 风险与合并条件

- **兼容性与性能**。没有新增表、常驻任务或全站扫描。样本上限仍为 25。显式请求增加有界的状态读取、配置行锁和条件写入，数据库失败时宁可停止并提示复核。没有对真实高负载或持久对象缓存做吞吐测量。新请求沿用原 options 存储并记录本次派发标识。Core 内部的 `accept_result()` 要求传入当前派发记录，缺失时拒绝写入。当前两个仓库内的调用方已同步，其他直接接入该方法的消费者需要核对。
- **内容和 SEO**。没有降低翻译门槛、强制公开或修改 canonical、hreflang、robots 的规则。实际获准写入的译文仍走既有清单、就绪、缓存失效逻辑。旧样本处理本身不应当作全站队列或外部缓存已验收的证据。
- **未覆盖**。生产升级和文件替换窗口、真实供应商及历史 HTTP 400、历史 AJAX 致命错误的原始触发条件、常驻对象缓存、长时间低访问量 Cron、非 InnoDB、其他共享 Core 产品、特定主题与 WooCommerce 组合、LiteSpeed/CDN 均未完成现场验收。指定分类和页面未处理，旧异常引用、三篇文章正文差异、永久重定向资源最终确认及原有 60 项缓存出队未补采生产证据。
- **建议**。先审 Core 的恢复、请求与条件写入，再审插件表单、锁和 ZIP。另获授权推送开发分支后需复核 PHP 7.4、8.3 及数据库 CI，再安排有回退点的预发布测试。现阶段不能凭旧 CI 合并两个远端头部。
