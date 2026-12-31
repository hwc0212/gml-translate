# local.9 反馈复核与 local.10 人工编辑标识候选

2026-12-21。**现场缓存验收结论仍为未通过。已在隔离环境修复“纯就绪重算使人工清单补译表单失效”的可复现路径；A123现场那次具体原因仍未证实。正文body_digest差异未定位、未修复。** 下述为封存的本地/NAS验收；本轮GitHub开发分支交付见[说明](README.md)，未访问生产、合并或部署。

## 交付与身份

- [GML Translate 2.11.2-rc.23-local.10 安装包](gml-translate-2.11.2-rc.23-local.10.zip)，内置Core0.9.39；499,510字节。
- SHA-256：`4d22be3950774355ac8d83c1cc9e1c0ac9295e7c2689fd7214c9dd2d26b52d46`（[校验文件](gml-translate-2.11.2-rc.23-local.10.zip.sha256)）。99个运行文件/52个Core文件逐项核验，ZIP CRC通过。
- Translate本地提交：`8f8b9f3ee62ceabc1daa0f72fad1594cd6917549`；Core：`fb5789cdf90786180e295659b0e4386fc646f16d`，精确锁与vendor一致。两个工作区干净。
- [最小运行diff：3个Core文件](MINIMAL_RUNTIME.diff) · [Core完整增量](gml-translation-core.diff) · [产品完整增量](gml-translate.diff) · [实际截图](SCREENSHOTS.md) · [数据汇总](ACCEPTANCE_SUMMARY.json)。

本地基线是Translate `b094551`（运行时`b216437`）/Core `bfc5812`，原local.9 ZIP SHA为49386eafabe10fac300fff1236b7278f20f3a8a4039fcfb93208238c03d099ac。封存验收时尚未推送；local.9的旧CI不算local.10的CI。新HEAD的GitHub检查以PR交付评论及实际运行记录为准。

## 现场材料：哪些已经证实

两份用户材料记载后台local.9及一次限定现场验收；本轮没有重查线上，也没有取得生产PHP逐字副本或原始verification-evidence.json。

缓存材料应保留“整体未通过”：六个指定资源的新匿名响应已进入签名/版本/snapshot后的正文比较；本次仍报render_fields_changed，且诊断只指出body_digest不同。此前缺签名的三个资源此次已有凭据，但不能据此泛化所有资源都已修复。迁移资源已进入独立迁移目标的HTTP200正文比较，不能写成全部语言、最终版本复核或确认出队通过。报告中的pending未收敛；单轮计数不能当作全部历史结果。

`GML_Cache_Proof::verify()`先验证凭据/HMAC/版本/snapshot，再比fields，之后才做最终语言/canonical/robots政策检查。`verify_migration()`遇正文不符即返回错误，成功分支的目标/关系末端复核和出队guard尚未在该现场记录中得到验证。调用链与材料吻合，不代表已经取得两端输入或找到了正文根因。

A123材料记录：旧A081后来正常保存；新断点保存一次被拒绝，目标仍空、源文和单资源范围未变，FR汇总136/151→142/151、translation fingerprint变化，此前已保存的人工译文回读一致。这些是现场报告事实，不是本轮的新增生产保存。汇总变化不是完整人工CAS快照前值，不能指认具体actor、失效字段或失败分支。A081恢复不证明local.9修过人工保存——local.9该类原样保留。

## A123隔离复现与真正比较字段

原生控制器：`admin/class-resource-review-admin.php::handle_request()`校验权限、nonce及共享确认，save_inventory分支使用隐藏的完整`gml_inventory_snapshot`。Approve/Reject的expected translation fingerprint不是该人工保存token。

Core `GML_Manual_Translation::inventory_snapshot()`含真实源文/上下文、所选resource key与源修订、清单/全局代际、按ID排序的当前共享引用及版本、目标TM整行或null，并在missing-only事务的锁定guard里再次读取。local.9还含每个引用的完整render_epoch。readiness汇总的百分比、calculated_at和translation fingerprint不直接进入这个token。

local.9原安装包在8个新合成DB中验证。151项清单先有136条FR人工译文，之后6条使用原生人工API逐项保存，再打开目标表单。独立PHP readiness worker在GET/POST之间重算时，实际Review汇总从136追到142，只有`resources.0.render_epoch`改变；源文、FR空值和refs=1保持不变。原生控制器的乐观前置token比较因此拒绝，未进入目标写入。

同时构造“6次真实写入发生在GET之后”，也得到136→142与相同错误。**这两条路径都能解释汇总变化：第一条是已证实的派生状态耦合；第二条仍应保守拒绝。现场缺完整快照，不能认定是哪一条。** [旧包对照](BASELINE_RESULTS.json)与[候选实际结果](A123_FINAL.json)分开留存，8个旧包场景不能算入候选通过数量。

## 最小候选

复用现有epoch选项行，写入`render UUID|edit UUID|timestamp`，不新增表、选项行、队列或独立任务系统。

- 正常源/译文/清单/缓存失效仍同时更新两个UUID，包括未审核资源的创建/删除ABA及源SQL故障后的缓存失效兜底；保留保守边界。
- 只有现有两处readiness reconciliation调用`invalidate_resources(ids,true)`：仍轮换渲染版本、内部缓存代际、同一outbox并唤醒原worker，但在原SQL upsert锁定的当前行中保留编辑UUID。没有先SELECT旧值再覆盖，因此独立源写者不能被旧派生结果吞掉。
- 人工快照使用编辑UUID，仍保留原源修订、清单/全局代际、共享引用、译文版本、目标空值、权限/nonce及事务二次校验。真实其他语言保存也仍使共享表单失效；不是让所有并发提交自动成功。
- 旧裸UUID或UUID|timestamp沿用首UUID作为初始编辑标识；空缺元数据按旧版兼容，非空无效编辑UUID/不支持的多段结构拒绝。旧表单跨升级因快照结构变化失败关闭。渲染读者仍读首UUID，缓存年龄仍读末尾timestamp，匹配token的确认仍保留元数据。

保留编辑屏障是为了继续覆盖未审核资源的创建/删除循环和源失效失败后的缓存兜底；审批版本服务没有改动。

未改正文规范化、proof VERSION2/HMAC/字段检查、迁移适配器、资源缓存worker、TM missing-only写入器、人工预备/局部AI保护类、门槛或索引政策。没有自动重提、覆盖、Keep source或强制完成。[关键保留文件](UNCHANGED_PROOF_AND_PROTECTION.json)及diff可核对。

## 最终安装包验收

[环境](ENVIRONMENT.json)：授权NAS内网容器，WP7.1.4/PHP8.3.33/MariaDB10.6.28，无主机公开端口；原生Plugin_Upgrader安装最终ZIP，没有运行源码覆盖。只有合成数据和测试身份；全站AI及ES/DE/RU/FR开启，真实模型/邮件出站阻断。

| 验收 | 实际结果 |
| --- | --- |
| 最终ZIP全量回归 | **273/273场景**；新增编辑标识16场景属于其子集，含原37个迁移和25个分类场景；[完整记录](FINAL_FULL.json) |
| A123专门对照 | **7个原生控制器/独立DB场景，181断言**；[逐项观察](A123_OBSERVATIONS.json) |
| 原生升级/回滚 | **16项检查、9阶段**；local.9活跃保护→local.10→local.9→local.10，旧表单拒绝、新表单可用，业务/四语/AI/保护保留；[记录](NATIVE_UPGRADE.json) |
| 浏览器 | **7项通过、JS异常0、4张实际截图**，只读回读FR manual、143/151汇总和Active保护；[记录](BROWSER_FINAL.json) |
| 静态与离线 | **319 PHP文件、42脚本**及vendor锁通过；[记录](STATIC_RESULTS.json) |

候选A123派生场景中，render版本改变、整个人工快照保持一致，原表单一次保存成功；人工行已提交但readiness暂时stale，之后143/151且仍incomplete。完整四语目标分别以新表单原生保存后共存，没有覆盖原有人工作品。真实6次写入、目标被他人先填、原文改变或新增引用继续拒绝，目标及他人数据保留，未自动重试；全局AI和局部保护不变、翻译队列0。A123保存进程HTTP/mail计数0；浏览器另有隔离站内读请求，未执行外部缓存维护。

新增16项还验证未审核ABA、源缓存兜底失效、旧格式、确认保留元数据、错误读取/写入回滚、独立写者出现在乐观检查与锁定检查之间，以及独立源失效在派生upsert前提交时不会丢失。273场景还覆盖既有四语并发、首次访问、Finish门禁与解除后的行为；当前A123专项及截图保持保护Active，没有为通过测试强行Finish。

这是隔离验收，不是A123现场修复或原六个生产缓存资源验收。此轮没有安装LiteSpeed做真实服务器缓存端到端，也没有测生产主题/外层缓存/真实模型；旧local.9的OLS结果不可冒充本包结果。新PHP7.4/8.3 CI状态见PR交付评论；全部并发交错和物理数据库故障未穷尽。

## 正文差异仍BLOCKED

用户已说明没有两端HTML。游标中的signed_digest/observed_digest是字段值JSON的诊断散列；它们不能提供首差异位置、类型或原文，也不能恢复签名前输入。本轮不把相同散列当作SVG、空白、缓存未清或第三方组件根因。没有真实两端输入，因此没有正文根因fixture、首差异证据或对应修复diff。

[最小证据清单与停止边界](BODY_EVIDENCE_HANDOFF.md)明确区分签名前输入和匿名回读输入。不能把两次普通GET当成这两端，不通过生产临时PHP、隐藏端点、数据库或空保存取得材料。若需原生一次性取证，需先准备有界、私有、只读的候选设计并另行授权安装/捕获，本轮未开发或启用生产采集。

迁移资源仍须在目标正文问题解决后验证全部必要语言URL、最终目标/关系版本、租约/锁和精确token出队；不清outbox、不强制verified或全站Purge。未收敛的待处理数量来自用户现场报告，本轮未唤醒生产队列。

## 安全、副作用、性能与回滚

来源、身份、权限、nonce和二次CAS未放宽。仅修改已有选项值，约增加37字节/资源；派生upsert增加有限字符串处理，没有新增HTTP或同步全站扫描。后台仍可能异步重算及产生原有内部失效/outbox，不能称零缓存副作用。真实并发编辑仍可能要求重新审核；候选仅修当前清单人工补译与纯派生重算耦合，不承诺全部编辑窗口永不冲突。

无schema迁移，旧版读首UUID/末timestamp兼容，原生回滚已验证。回滚恢复local.9正常插件包并保留TM、保护、业务数据及outbox，不执行卸载清库；旧版会恢复保守派生冲突。不能把人工行、源内容、全部语言就绪、远端清理当作一次原子回滚。

生产继续HOLD。本包仅供审阅和另行获准的测试；不恢复A123剩余保存、不解除文章/分类/汇总页保护、不处理生产分类或页面，也不因为换版本消除失败记录。原有AI/缓存worker在未来安装后仍遵从原规则，本轮没有授权该安装或任何生产缓存操作。

## 证据局限与夹具修正

初始种子一次超过原生100行上限被正确拒绝，改为按接口分批、在全新v2 DB后才计数；[原始记录](INITIAL_FIXTURE_CAP.json)保留。source overlay的16场景只是预检，不替代最终ZIP。静态命令误加了需要.git目录的--source参数，改按既有vendor核验，并在本地逐文件对照Core commit；[原始记录](INITIAL_STATIC_SOURCE.json)不算运行缺陷。启动脚本相对目录错误和浏览器缓存镜像ID错误都未改变运行包，修正后才执行最终验收，浏览器只读通过记录单独保留。

**现场整体未通过；派生冲突隔离复现及本地候选通过；A123具体现场根因未证实；正文未修；生产未部署。**

## 收尾核对

[最终校验](FINAL_VERIFICATION.json)确认原ZIP CRC/SHA、99/52运行文件和精确Core提交，两个工作区干净。[清理记录](CLEANUP.json)确认只移除本轮6个容器、内部网络和测试认证文件；无命名卷、未动共享镜像或其他项目，没有执行Finish。没有把cookie、数据库凭据或原始客户现场附件加入审阅包。
