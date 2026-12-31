# GML Translate local.29 隔离验收报告

2026-12-31 · 北京时间 · GitHub 开发候选 · 未合并、未上线

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.29.zip) · [Translate PR #3](https://github.com/hwc0212/gml-translate/pull/3) · [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1)

## 结论

**可交付试装，生产原批次保持不动。** 在 NAS 合成数据中，旧批次的 12 个阻塞项可以安全交给两类独立保护。8 个历史语言任务逐行原地冻结，另 4 个语言缺口对应同一个不可核实的外部共享源标识，转为 1 条覆盖所有语言的保护。12 个缺口均有保护归属，未产生译文、删除或完成标记。普通 Finish 仍会拒绝这批缺项。安装升级本身不会触发转交。

| 交付 | 核对结果 |
|---|---|
| WordPress 插件 | 2.11.2-rc.23-local.29，源码提交 `b630e8c9643be15f1c8443cc666c503d138052e4`，基线 `a764aa7` |
| Core | 0.9.60，源码提交 `d625d791afd923a3a7317d0aa66c4b8c4b810d03`，基线 `7364403` |
| 安装包 | `gml-translate-2.11.2-rc.23-local.29.zip`，738,110 字节，SHA-256 `5726139dfdb8b11d15e9d6505159b44659410eed835cb503bf40f786f4998d64` |
| 包一致性 | ZIP CRC、根目录、102 个文件和锁文件内 54 个 Core 文件逐一校验。NAS 重新核对 ZIP 摘要及解压文件，浏览器所用插件目录再核对 102 个文件。 |
| 环境 | 专用 NAS 内网，WordPress 7.2、PHP 8.3.33、MariaDB 10.6.28，Chromium 156.0.8078.79。无主机端口，浏览器仅允许隔离站。数据库夹具有独立前缀、HTTP 拦截和禁用外部服务的配置。 |

GitHub 提交沿用此前的隐私邮箱。Core 文件树与 NAS 验收版完全相同，插件源码仅同步锁文件中的 Core 提交号。锁文件不打入 ZIP，以上安装包与隔离站验收包逐字节相同。

## 三处风险与改动

1. **跨语言误拦截**。普通资源批次保持原逻辑。历史任务按队列 ID 加源标识、源语言和目标语言冻结，提供方调用前也检查语言对。路由信息不全时保守拦截。同标识 en→zh 受保护，en→it 可正常入队。其他未被保护的标识仍可走 zh。仅限外部共享且无法核实的源标识采取所有语言保护，未来出现新引用、原文或新语言时继续生效。
2. **归档行被修改**。沿用原表，不复制原文、不改队列状态，另存完整行摘要。检查领取、显式请求、恢复样本、延后、调优先级、失败对账和已完成记录清理。行发生变化时恢复会拒绝，保留保护供复核。数据库外部直写、旧版后台写操作无法由本版完全阻止。
3. **降级兼容**。沿用可被 local.28 读取的 v2 资源保护和 v3 多批登记。在对应批次中附加带校验的独立保护，保留原资源和原批次名额，每站最多 4 个名额。转出后原页面新内容恢复正常 AI 规则，未转交的其他批次保持原覆盖。旧版读取时扩大到原批次范围。新版本可再次识别独立保护。没有增加表或另建任务系统。

实现见 Core 的 `src/class-manual-holds.php`、`class-manual-publish.php`、`class-manual-resource-publish.php` 及入队、工作器、显式请求、提供商、样本控制的调用点。产品改动集中在 Manual Publishing、Page Workflow 和安全后台初始化。[插件代码差异](https://github.com/hwc0212/gml-translate/compare/a764aa79063f35cbb9cc86448478e583b445a462...b630e8c9643be15f1c8443cc666c503d138052e4) · [Core 代码差异](https://github.com/hwc0212/gml-translation-core/compare/73644034c1916851991d2e4df35f9863809a2202...d625d791afd923a3a7317d0aa66c4b8c4b810d03)

## 使用与回退

- 先在 Manual Publishing 选择资源批次，查看当前清单和剩余明细。普通 Finish 不会忽略历史任务或共享标识。选择 **Review independent protection** 预览，无写操作。
- 仅接收不在当前目标中的未领取 pending 任务，要求零次尝试、未处理、原文哈希一致且无翻译或其他冲突。未知共享标识要求本批范围外、确有当前引用、无可核实源文、无 TM 和队列记录。移交时每个受保护资源的当前清单和目标语言就绪记录都要完整，包括 new_assets 的基线成员。复核清单、源修订、译文指纹、批内成员、外部引用、登记、语言配置及任务行。
- 每批最多 64 项独立保护、合计最多 1,000 条待核实外部引用。资料不足、超过限制、存在并发任务、待审样本、真实批内缺译或状态不一致时，保留原保护。整批交接，不能勾选一类而放走另一类。
- 若今后另获批准，分别勾选对应风险，输入 **TRANSFER** 后提交。需管理员权限、有效 nonce 和当前快照。确认时使用现有工作器租约及 InnoDB 事务复查，写入前后核对登记。其他需要复核的情况不应绕过。
- 转出后在 **Independent protection** 可核对保留的语言对和共享标识。恢复需新的 **Review restoration** 预览、勾选并输入 **RESTORE**。恢复到原有批次保护，任务仍冻结，既不重试也不调度。没有自动到期或一键解冻。
- **正式回退顺序**。保存同一时点插件包、数据库备份和保护明细。在 local.29 逐批恢复并读回原保护和队列摘要，确认没有在途写入后再切回 local.28。若恢复提示记录变动或资料不足，停止降级并保持保护。切换代码后核对语言和批次，禁止借旧版操作归档行。直接换回旧版仅测试了保守读取与无关任务执行，不作为正式操作流程。未承诺更早版本、并行混跑或单独回滚数据库安全。

## 隔离验收

| 覆盖 | 实测与证据 |
|---|---|
| 最终包专项 | 54 个独立场景、889 条通过断言。含 51 个首轮场景及后补双提交、失效样本、旧版无关任务对照。下方附专项场景汇总。 |
| 资源与人工译文 | 两篇文章、一页仅新增资产、一个分类，246 个保护身份，四语各 140/140、151/151、101/101、67/67，16 个就绪记录。980 条人工 TM，8 条历史任务，1 个共享标识由外部 1 个分类和 15 个标签引用。仅历史、仅共享、两类并存及交接前未处理对照均通过。 |
| 语言与任务 | 启停再启用目标、重复发现、显式请求、优先级、失败重试、状态漂移、样本恢复及原生后台 defer 操作均未放行或改写归档行。交接和恢复未增加定时任务。受保护任务触达模拟提供商 0 次。正对照由模拟提供商刻意抛错，可见同一允许项的重试调用，未将调用次数当成任务数。 |
| 共享和多批 | 共享源重现、添加引用、动态成员加入、另一批次登记新身份及恢复前后相互独立。任一批次仍保护同一源文时，继续拦截该源文。 |
| 真实并发 | 同一管理员身份的两个独立 PHP 进程分别预览同一份快照，同时提交转交和恢复，每轮恰好一个提交成功、一个返回 gml_manual_busy。另一个数据库连接在交接提交前看见原保护，插入成员和队列等待锁超时。预览后已提交的变化会使旧确认失效。 |
| 冲突与恢复 | 领取、尝试次数、修订/代际、实际译文、配置、引用和归属变化、缺失审批、权限、nonce、忙租约、读写与提交前故障、重复提交、篡改标记、恢复时漂移等均拒绝危险操作。提交故障通过隔离库查询过滤器令提交语句失败来模拟，未模拟提交成功后丢失网络回执。 |
| 版本往返 | 真实 local.28 包建立的批次在 local.29 可预览和转交。两组独立用例分别在同一数据库中完成恢复后回退再升级、直接退回再升级。旧版工作器对照仅收到无关意大利语任务，归档行和人工译文未变化。 |
| 原生浏览器 | 最终 ZIP 解压激活，登录后台完成预览、分别勾选、转交、展开明细、恢复、刷新检查。未捕获页面脚本异常。恢复后再读库 5 项通过，确认原来 12 项、8 行 pending、priority 8、attempts 0、原错误记录和 980 条人工译文保留。 |
| 数据库全套 | Core 的 WordPress + MariaDB 套件按预期完成 289 个场景，退出码 0。覆盖保存、队列、工作器、手工编辑、缓存、跨资源跳转、分类清单、升级和卸载。单独数据库检查与本套件分列。 |
| 产品与语法 | 40 个集成脚本、产品 191 个 PHP 文件、Core 159 个 PHP 文件、4 个 JS 文件通过。PHP 8.3 对既有 LiteSpeed 测试桩的动态属性 last_error 有 1 条弃用提示，来自测试文件。首次本地 CLI 未加载 DOM 和 ctype，加载项目已有扩展后从头重跑通过。 |

专项测试均保持全站 AI 功能开启，工作器由隔离夹具驱动，使用模拟提供商。通用回归中另有专门切换暂停/恢复的独立测试数据库。验收后已回收本轮的临时 NAS 容器、网络和合成数据库。未连接真实 AI、客户站、外部 CDN 或生产数据库。

## 证据边界和生产待验

本次没有读取或改变任何生产批次。原站 8 行的完整数据库字段、16 条外部引用是否仍属同一代际、是否有未完成的显式请求、库表引擎及当前运行配置都需要以将来获准的只读预览为准。不能凭后台 12 项数量预判一定能转交。未测试其他数据库引擎、超大规模、全部主机扩展、混合版本并发、真实提供商或实际站点缓存。若未来批准验收，先核对原保护与只读预览，两类风险、数量、语言和外部引用逐一一致后再另行授权写入。生产验收应比较任务完整行、其他批次、既有译文、工作器实际派发及全站 AI 开关，不以页面提示或待处理数下降代替。

截图来自 NAS 隔离站。01 为原批次，02 为转交审批，03 为独立保护，04 为恢复，05 为恢复后的 12 项。所有 ID、哈希及翻译内容来自合成数据。

## 后台截图

### 转交前的原保护批次

![转交前的原保护批次](screenshots/01-active.png)

### 分别核对历史语言任务和外部共享源文

![分别核对历史语言任务和外部共享源文](screenshots/02-transfer.png)

### 转交后的独立保护明细

![转交后的独立保护明细](screenshots/03-independent.png)

### 恢复原批次前的独立确认

![恢复原批次前的独立确认](screenshots/04-restore.png)

### 恢复后重新显示 12 项阻塞

![恢复后重新显示 12 项阻塞](screenshots/05-recovered.png)

<details>
<summary>54 个专项场景与断言数</summary>

负向用例要求操作被拒绝、原保护保留。表中错误代码对应已验证的拦截结果。允许项可能在模拟提供商抛错后再次尝试。

| 场景 | 通过断言 | 预期与实际一致的结果 |
|---|---:|---|
| `duel-double-confirm` | 24 | `one writer per action` |
| `duel-stale-sample` | 19 | `one writer per action` |
| `final-a-only` | 15 | `protected` |
| `final-ab` | 24 | `protected` |
| `final-attempts` | 10 | `gml_hold_queue` |
| `final-b-only` | 20 | `protected` |
| `final-baseline` | 21 | `protected` |
| `final-busy` | 10 | `gml_manual_busy` |
| `final-claimed` | 10 | `gml_hold_queue` |
| `final-compat` | 32 | `protected` |
| `final-corrupt` | 20 | `blocked` |
| `final-cross` | 31 | `protected` |
| `final-drift-clean` | 20 | `drift-blocked` |
| `final-drift-reconcile` | 20 | `drift-blocked` |
| `final-expired` | 10 | `gml_hold_claims` |
| `final-external-source` | 10 | `gml_hold_references` |
| `final-external-stale` | 10 | `gml_hold_references` |
| `final-failed` | 10 | `gml_hold_queue` |
| `final-generation` | 10 | `gml_hold_inventory` |
| `final-legacy-active` | 32 | `protected` |
| `final-member` | 11 | `gml_hold_missing` |
| `final-multi-rest` | 28 | `protected` |
| `final-multi` | 25 | `protected` |
| `final-new-key` | 11 | `gml_hold_missing` |
| `final-new-lang` | 10 | `gml_hold_inventory` |
| `final-new-queue` | 11 | `gml_hold_queue` |
| `final-new-ref` | 11 | `gml_hold_changed` |
| `final-no-a` | 10 | `gml_hold_changed` |
| `final-no-b` | 10 | `gml_hold_changed` |
| `final-not-ready` | 10 | `gml_hold_readiness` |
| `final-owner` | 10 | `gml_hold_changed` |
| `final-permission` | 10 | `gml_hold_permission` |
| `final-priority` | 25 | `protected` |
| `final-queue-drift` | 10 | `gml_hold_changed` |
| `final-race` | 25 | `protected` |
| `final-read` | 11 | `gml_hold_read` |
| `final-restore-drift` | 21 | `gml_hold_drift` |
| `final-restore-write` | 21 | `gml_hold_write` |
| `final-restore-wrong` | 21 | `gml_hold_changed` |
| `final-restore` | 24 | `protected` |
| `final-retry` | 22 | `protected` |
| `final-rollback-db` | 11 | `gml_hold_write` |
| `final-rollback` | 35 | `protected` |
| `final-sample` | 10 | `gml_hold_claims` |
| `final-shared` | 22 | `protected` |
| `final-source` | 10 | `gml_hold_queue` |
| `final-stale` | 10 | `gml_hold_inventory` |
| `final-suite-independent` | 13 | `protected and restored` |
| `final-tm` | 10 | `gml_hold_missing` |
| `final-token` | 10 | `gml_hold_changed` |
| `final-unrelated` | 31 | `protected` |
| `final-upgrade` | 11 | `protected` |
| `final-word` | 10 | `gml_hold_changed` |
| `final-write` | 11 | `gml_hold_write` |

</details>
