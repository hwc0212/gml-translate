# A081：人工空缺补译保存冲突的定点调查

日期：2026-12-21。**已证明一种与现场现象相符的保守冲突路径：共享资源的 render_epoch 改变即可使整个编辑快照 token 失效，即使原文、目标空值和引用资源数量不变。尚不能证明这就是现场 A081 那次冲突的原因。** 本轮未改人工保存代码、未重试生产保存、未解除保护。

## 输入证据和范围

用户提供的历史观察显示：local.8 的一个人工空缺补译仅提交一次，返回 `gml_inventory_conflict`；失败后源文仍相同、目标仍空、引用范围仍为一个资源。但未保存同次 GET 对应的完整前值快照，无法据失败后汇总定位具体变化字段。本轮未重新读取或写入生产，不恢复现场批次。客户资源身份和批量保存明细不上传。

本轮使用最终 local.9/Core0.9.38 包在 NAS 原生安装；人工保存相关文件和 local.8 **逐字节相同**，因此可核对同一逻辑，但不等同已拿到生产 PHP 副本。参见 [零运行时代码变更说明](RUNTIME_DIFF.txt) 和 [关键文件哈希](../PROTECTED_INVARIANTS.json)。local.9 的运行时增量只解决另一个跨资源永久跳转消费者问题，不宣称 A081 保存问题已修复。

## 实际 GET→POST 调用链

1. 产品 `admin/class-resource-review-admin.php:108` 的 `render_inventory_editor()` 调用 Core `GML_Manual_Translation::inventory_snapshot()`，表单携带该完整快照的 hash token。
2. POST 在 `handle_request():13` 校验管理员权限、nonce、当前语言/资源及共用范围确认；`save_inventory` 分支使用 `gml_inventory_snapshot`。同控制器中的 `_expected_manifest_*` / `_expected_translation_fingerprint` 等字段属于 Approve/Reject 流程，不能把它们当成人工保存所用快照。
3. Core `src/class-manual-translation.php:172`：快照要求当前 complete 清单、当前 global generation、当前资源源修订和可取的真实源文；包括源文/上下文、所选 resource key/清单代际/修订、当前 hash 的有序共享资源列表、每个引用的 manifest generation/fingerprint/global/state/source_revision、该目标语言 translation_generation、每个引用的持久 render_epoch，以及目标语言 TM 整行或 null。
4. `save_inventory():203` 比较整体 token 且要求目标为空，再在 `insert_missing_batch` 事务的锁定 guard 中重新读取并比较。已有译文绝不覆盖；失败保留其他写者数据。

**token 不包含** readiness 的 `calculated_at`、百分比、machine status 或 Review 汇总的 translation fingerprint。不能说“就绪摘要显示变了，所以它本身直接导致冲突”。真正发现的耦合是派生处理可能调用既有失效路径，改变 token 中的 **render_epoch**。

该 epoch 的已有用途是阻止未人工审核资源发生创建/删除再创建等 ABA 后，旧表单仍被接受；不能不经设计审查直接删除这一版本栅栏。

## 隔离复现与实际结果

13 个全新合成数据库，均原生安装最终 ZIP；共 **136 个断言通过**，52 个 setup/install/identity/audit 阶段退出 0。WordPress7.1.4、PHP8.3.33、MariaDB10.6.28。真实控制器在 `WP_ADMIN` 的 CLI 夹具中执行，使用原生权限、nonce 和重定向处理；这是控制器/数据库测试，**不是 A081 生产浏览器复现**。

合成源文采用附件短句 `Compare the installation`、西语候选 `Comparar la instalación`。全站 AI ON，ES/DE/RU/FR，原生 v2 首次发布/整页保护保持 Active，真实提供商出站禁止。保护从未解除，翻译队列没有新增。未触发外部缓存适配器清理；正常保存/重算的内部失效与 outbox 联动保留，不声称零内部缓存副作用。

| 场景 | 比较前实际变化 | 原生结果 |
| --- | --- | --- |
| plain | 无 | manual_saved；值精确回读 |
| unchanged-readiness | 执行重算，但版本/epoch 无变化 | manual_saved |
| other-language | 同资源另一语言保存后，仅 `resources.0.render_epoch` 变；原文相同、西语仍空、refs=1 | conflict；西语仍空 |
| delayed-readiness | 另一条译文在 GET 前已保存；GET 后才重算；仅 render_epoch 变 | conflict；没有 GET 后同条译文写入 |
| parallel-readiness | 独立 PHP worker 在 GET/POST 间执行真实重算并提交；仅 render_epoch 变 | conflict |
| unrelated-resource | 无关资源译文保存，所选资源快照不变 | manual_saved |
| same-tuple | 同条西语被另一写者先保存，TM/epoch 变 | conflict；先保存的人工作品完整保留 |
| source-change | 原文修订导致当前快照不可用 | conflict，无新写入 |
| new-reference | 当前共享引用 1→2 | conflict，无越界保存 |
| scope-change | POST 换为另一资源，却提交原资源 token | conflict |
| type-change | 加入公开 term 引用，并用其类型/key 提交原 post token | conflict；不是物理转换 post_type 的测试 |
| csrf | 无效 nonce | 保存前拒绝 |
| permission | 无权账号 | 保存前拒绝 |

证据：[RESULTS.json](RESULTS.json)、[TESTS.json](TESTS.json)、[EXTRA_TESTS.json](EXTRA_TESTS.json)、[PARALLEL_TESTS.json](PARALLEL_TESTS.json)，测试夹具 [harness/audit.php](harness/audit.php)。`A081_OBSERVATION` 中 after 表示夹具干扰后、控制器 POST 比较前的快照，不能把 plain 的 `target_empty_after:true` 误解为成功提交后仍为空；成功后的精确 TM 回读有独立断言。

plain 还验证了保存与就绪的三个阶段：人工行已提交且精确存在时，汇总仍 `stale`；现有 worker 后为 `incomplete`（只翻了 1/2 片段）；继续逐项重新审核并保存四语所有合成内容，worker 后四语才全部 `complete`。没有用汇总延迟当作保存失败，也没有降低门槛或强制 ready。

## 结论与最小方案

现有保存是**较粗粒度的保守冲突检查**，并非仅判断“本条原文或本语言译文变化”。同资源其他语言写入或延后就绪重算可以令旧表单失效；无关资源保存、无变化的重算不会必然冲突。前后仍空和引用数量一样，不能证明完整 token 没变；但也不能据本次隔离复现就指认现场具体是谁何时改了 epoch。

目前没有证据支持放宽 CAS、移除 epoch、覆盖已有译文、自动重试或强制解除保护；本轮运行时 diff 为零。统一提示只提 Source/translation，未充分表达 shared resource version，存在诊断体验缺口。

可供后续单独审核的最小界面方案（**未实现、未放入 local.9**）：把通用文案说明为“原文、目标译文或共享资源版本已变化，原译文保留，请重新审核”。若需要精确列出变更字段，当前只存完整单向 token，不能还原用户打开页面时每个字段的值；需要先设计有界、受保护的分类指纹，仍校验完整 token，不添加持久大型诊断系统，不输出 SQL、nonce、cookie 或客户原文。不能凭当前页面状态猜“本次是 epoch 冲突”。

## 网站侧后续最小操作与缺口

生产批次继续 HOLD，现有文章、分类和汇总页保护保持 Active。当前无生产写入授权，不重试 A081、不 Finish。

如用户后续重新批准本项保存：保留候选文本，正常重新打开原生编辑入口，从当前页面重新核对源文、语言、共享范围和目标仍空；重新确认后仅提交一次。若目标已有内容就停止，不覆盖；若仍冲突就保留错误并停止，不连续点击。原生内部就绪/缓存联动仍可能发生；全站 AI 和局部保护不需关闭。

如需精确定位现场本次或未来某次冲突，最少缺同一次 GET/POST 之间的安全版本分类快照与时间关联（字段名、摘要、引用数量即可）；失败后的 Review 汇总 fingerprint 无法倒推出先前快照。无需 API Key、连接测试、批量重试或重新采集整站数据。

本轮没有专属 A081 安装包，因为没有修改该逻辑。回滚本次调查不需要动数据库；舍弃夹具/报告即可。生产若后续正常人工保存成功，不能把多语言就绪、内部失效和外部缓存当作一个可原子回滚事务；保护释放仍须单独走现有条件和授权。

早期测试夹具漏填 PHP `$_REQUEST`，原生 nonce 校验正确拒绝；修正模拟 HTTP 环境后才计入通过。该夹具问题不是产品 Bug。13 场景的实际记录均保留，无 nonce、cookie 或凭据输出。

状态：**附件现场问题仍待准确归因；隔离保守冲突路径已复现；原保存保护未改；未进行生产修复或重试。**
