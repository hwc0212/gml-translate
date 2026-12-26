# GML 分类清单同步候选验收 — 2026-12-18

结论：本地候选和 NAS 隔离验收通过。GML **2.11.2-rc.23-local.7** / Core **0.9.36**。已原生安装并核对最终 ZIP 的 99 个运行时文件、52 个 Core 文件，运行时无源码覆盖。不是生产修复完成声明；此处记录打包验收时的冻结状态；后续只获准推送开发分支和更新 PR，未合并或上线，没有处理生产分类 511、页面 11525 或解除生产人工保护。

## 包与真实源码

- 安装包：[gml-translate-2.11.2-rc.23-local.7.zip](gml-translate-2.11.2-rc.23-local.7.zip)，496297 字节，CRC 通过。
- SHA-256：`78392388b03e3ac9725141c64271b9d2f542fb59a2fd87ca966ed8d477189ed3`。
- Translate 本地分支 `codex/2.11.2-rc.5-review`，commit `11dafca44c07801ef7b2384c7b601301c82677b5`。
- Core 本地分支 `codex/0.9.17-review`，commit `d3a892fa058a6b84ef1c7664ad7d9226fef726fb`。产品锁文件的 commit、版本和全部 52 个 SHA-256 匹配本地 Core 提交。两个仓库工作区干净。
- 基线 local.6 / Core 0.9.35：见 [BASELINE.json](BASELINE.json)。最小候选 [Core diff](gml-translation-core.diff)、[产品 diff](gml-translate.diff)；运行时仅改现有清单管理器和发现器，另有版本、锁及测试文档，不新增插件、队列、表或源哈希算法。

## 已证实的执行缺口与修复

原 term revision 包含名称、slug、description、parent、count，并不包含文章正文。文章正文引起归档摘要改变但计数不变时，原 post 保存链路没有通知已知分类及祖先清单。隔离站原生安装原 local.6 ZIP、校验 99 文件后，真实 WordPress 保存同一文章的新正文，测试在“分类及祖先应 stale”断言失败；local.7 同场景通过。证据 [BASELINE_COMPARE.json](BASELINE_COMPARE.json)，这是 WordPress/MariaDB + 合成 HTML 的 A/B，不是对生产源码逐字身份或生产事件顺序的证明。

调用链：`pre_post_update` → 公共 taxonomy 及祖先预失效 → WordPress source SQL → `transition_post_status` 后置失效；关系增删通过原生关系 hooks 覆盖旧/新集合，`edited_term_taxonomy` 覆盖实际延迟计数写入，term parent/slug 编辑覆盖旧/新祖先和已登记后代 URL。源写入前无法读取或持久记录失效时，通用 503 停止该次写入，不泄露 SQL；已提交后的故障不倒写旧正文，保留既有 dirty/CAS 和诊断等待恢复。

后续复用 `process_dirty` → `discover(subject, '')` → 权威源文渲染 → 清单 CAS → 各语言 readiness 重算。不会由该纯清单路径新增 AI 任务。术语/人工译文资产按原身份复用。term 后台渲染新增既有 page-cache epoch 校验，配合现有 stale UUID，拒绝跨过源文写入或后置失效故障的旧渲染；不降低版本或索引门禁。既有有界恢复额外识别 complete term 的实时 revision 不匹配，处理旧/延迟计数状态。

## 最终安装包实际验收

环境：NAS，WordPress 7.1.4 / PHP 8.3.33 / MariaDB 10.6.28-MariaDB-ubu2204；独立临时数据库和独立 WordPress 文件卷、internal Docker 网络，无映射主机端口；提供商和邮件出站阻断，仅 mock 提供商及合成素材，没有生产数据。DB 限额 2 GiB，未 OOM。详见 [ENVIRONMENT.json](ENVIRONMENT.json)。

| 项目 | 实际结果 | 证据 |
|---|---|---|
| 最终 ZIP 全量 WP/MariaDB 回归 | 212/212 场景通过；包括下列 17 个分类场景 | [FINAL_FULL.json](FINAL_FULL.json) |
| 分类专项 | 17/17，914 个断言通过，17 个场景提供商尝试均为 0 | [TAXONOMY_FINAL.json](TAXONOMY_FINAL.json) |
| 实际浏览器 | 5 阶段，152 个断言通过，无 JS 异常 | browser-*.json 与 [截图页](RESULT.html) |
| PHP / 离线回归 | 317 个文件语法、42 个离线脚本通过，Core lock 通过 | [STATIC_RESULTS.json](STATIC_RESULTS.json) |
| 原生安装与升级 | fresh 安装校验通过；local.6 活跃 v2 保护升级后状态逐字保留，正文、译文、队列和全站开关未变 | [NATIVE_INSTALLED.json](NATIVE_INSTALLED.json)、[UPGRADE.json](UPGRADE.json) |
| 全站 AI 正向对照 | 保护解除后，未保护合成资源仍入队四语并完成 4 次 mock 提供商调用；已有人工译文逐字不变，真实提供商传输 0 | [NATIVE_CONTROL.json](NATIVE_CONTROL.json) |

分类矩阵包括：同计数正文/摘要变化；孙级分类向祖先同步；第二篇发布、关系移除/恢复；延迟计数前后两次 CAS；parent/slug 变化的后代 canonical 与旧/新 URL 缓存记录；发布/转草稿/再次发布/彻底删除；WP 查找失败、真实 SQL 读取失败、manifest UPDATE 失败、dirty CAS 失败；写入后故障及恢复；旧 complete/revision 不符恢复；独立 PHP 旧渲染与正文或路由改动交错；两个独立 PHP 源写入竞争及安全重试；预失效后的旧渲染跨越后置 UPDATE 故障；私有 taxonomy 不改公开清单；205 个分类引用的有界脏任务与溢出恢复。旧 manual 和 auto 行、原队列、全站 AI/四语选项逐字比对，未提高优先级或重置全站 backfill。

高扇出场景使用现有批处理分批收敛，发生 404 次合成源 HTML 请求，包含保守重复发现，不是一次请求扫描全站，也不代表生产耗时。提示列表保留上限，未入提示列表的资源仍以 stale 清单为权威；没有丢弃清单状态或假装完成。

## 原生四语和人工保护效果

1. 两篇已发布合成文章共享旧段落，位于孙级分类；给两个真实文章键启用原生保护，全站 AI 和 ES/DE/RU/FR 均保持开启。
2. 正常 WordPress API 修改 Alpha 正文，计数不变。当前分类和两级祖先先变 stale，再由现有 worker 同步，出现新段落，同时保留 Beta 仍引用的旧段落。已有人工译文不被覆盖。见 [ui-edit.json](ui-edit.json)。
3. 修改后的首批 16 个匿名四语请求并发执行，缺译仍维持原有索引门禁；后台原生手动入口能读取并保存新原文的 FR 译文。只补 FR 后，ES/DE/RU 仍各缺一项，Finish 明确拒绝并保持保护。见 [browser-pending.json](browser-pending.json)、[browser-fr-blocked.json](browser-fr-blocked.json)。
4. 四语人工补齐后正常 Finish；2 篇文章 + 3 个分类共 20 个语言资源组合均 eligible。匿名 20 个 URL 为 200、自指 canonical、6 条 hreflang，无不该有的 noindex。法语分类同时显示 Alpha 的新人工译文与 Beta 的旧人工译文。见 [browser-finish.json](browser-finish.json)。
5. 多次四语 GET 后保护已解除且目标新任务 0；随后另加未保护合成资源正向对照，四语 mock 任务正常完成，证明未停全站 AI。先前“队列 0”与此后的“4 条正向对照任务”是不同阶段，不能混算。见 [ui-inspect.json](ui-inspect.json)、[NATIVE_CONTROL.json](NATIVE_CONTROL.json)。

截图是实际 WordPress 测试站，界面中的英文前缀是合成翻译标记，不是生产译文或新产品文案。当前后台总览里还有未选择合成资源的完整度/回填提示；仅验收上述目标资源，未用全站回填美化数字。错误 tab 的旧截图已正确标记为队列页，不冒充 Page Progress；另补了真实 Page Progress、Review 和 AI 设置截图。

## 缓存、性能与恢复边界

此次失效沿用原有 `invalidate_resources`：会登记资源缓存 outbox，并轮换共享内部 page-cache generation。未涉及资源的清单和 readiness 不改，但其内部页面缓存可能失效，因此不能承诺严格单页或零缓存副作用。路由变化保存旧/新后代 URL。没有调用生产缓存，也未在本轮架设真实 LiteSpeed/CDN；外部任务提交不等于匿名旧缓存已清除，真实外部缓存验收仍待另行安排。

源保存依赖失效与源 SQL 并非跨站原子事务。预写故障会阻止该次源操作；源 SQL 已提交后的失败通过既有 dirty/恢复修复，不声称可整批事务回滚。全数据库持续不可写、第三方直接 SQL 绕过 WordPress hooks、特殊主题依赖图、自定义 permalink 过滤器和真实持久对象缓存等未穷举。本轮原生前台采用短段落，归档摘要与正文源身份一致；不据此保证所有截断/拼接后形成不同源身份的自定义摘要都自动属于同一局部保护。原有保护边界和共享范围确认继续适用。

源保存的代价随相关已登记分类/祖先数量增长；route 编辑为识别已知后代按 128 行分页读取该 taxonomy 的已登记资源。高扇出与并发正确性已验证，但没有生产吞吐或共享主机性能结论。保守 epoch 冲突可能多一次重试。

升级不会为所有旧 complete、计数相同且没有后续事件的清单发起全站扫描。原先只凭计数无法发现的旧内容残留，仍可能需要获准后使用原生单资源纯清单刷新；本轮没有执行生产 511 或 11525。源站原有 noindex、manual 译文和索引阈值不应改动。

回滚候选可切回保留的 local.6 原包，但回滚代码不会倒回正文、已保存清单或外部缓存请求。应保留既有业务数据及活跃人工保护，先核对具体资源当前源版本，再按另行批准的纯清单入口恢复；数据库故障先恢复存储并通过既有重试，不能绕过门禁强制 Finish/index。隔离环境已验证故障恢复和活跃保护升级，不是生产恢复演练。

## 证据区分与尚未覆盖

客户现场复验另行保留，未上传到公共仓库；不作为本候选的生产源码身份或生产并发验收证据。

源码/安装包已核对，隔离复现与本地修复通过；生产 PHP 字节身份、生产真实并发、实际外部缓存、真实 AI 模型及 WooCommerce/GML SEO 嵌入宿主的本轮端到端验收未覆盖。NAS 本轮为纯 WordPress 分类，通用公共 taxonomy hooks 不等同于已经跑过 WooCommerce 产品分类实站。已有大量回归保留，不能宣称已消除所有竞态。

开发期曾遇到并已纠正的夹具问题：父进程持有源写入 lease、跨进程后沿用旧的请求内 options 缓存、SAVEQUERIES 全量留存引起 128 MiB 超限、刚启用固定链接时尚未在新请求建立 taxonomy 规则、保存后比较了旧 post identity，以及缓存浏览器入口/目录读取权限。没有通过加大插件内存、改索引政策或停 AI 让测试通过。最终结果全部来自同一最终 ZIP 的独立重跑。

打包验收后用户追加授权推送开发分支并更新 PR。运行时代码已冻结；本候选目录仅补充安装包、脱敏证据与截图。精确推送 HEAD 和 Actions 状态以 PR 交付评论为准。生产安装、刷新旧资源、维护外部缓存和解除生产保护均未授权执行。

NAS 本次专用容器、3 个临时文件卷和内部网络已清理，合成数据库凭据与浏览器 cookie 文件已删除；共享镜像、缓存和其他项目保留。见 [CLEANUP.json](CLEANUP.json)。
