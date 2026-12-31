# GML Translate 2.11.2-rc.23-local.15 与 Core 0.9.47 验收报告

2026-12-23 · NAS 隔离环境 · 北京时间（截图使用 UTC）

**local.15 隔离验收通过，生产未验收。暂不合并或上线。** 相对 local.14 修复两个阻断项和一个诊断问题。[产品源码](https://github.com/hwc0212/gml-translate/commit/f8e4ab14e974e7d3e5a0c59fbc789419da16bb6c) · [Core 源码](https://github.com/hwc0212/gml-translation-core/commit/28071fef359fb8ca12655baacca94555b1e70b98) · [安装包及 8 张截图](README.md)

## 按影响排序的发现

| 优先级 | 复现证据 | 候选处理 |
| --- | --- | --- |
| P1 内部缓存读取及写入时点 | 读取 transient 期间切换页面缓存代际或出现购物车状态，旧响应仍命中。渲染尾段切换为 503 仍写入。缓存读取抛出的异常可逸出处理函数。 | Core `class-output-buffer.php` 142、225、354–435 行。读取后及写入前重查缓存键、身份、状态码、响应头和表单标记。未启用签名适配器时复核当前公开策略。签名路径继续检查 proof、快照和版本。将大小及内存检查提前。缓存层异常时保留正常渲染流程。 |
| P1 CSS 登记异常分支 | 待登记标记首次写入失败，原兜底直接登记资源。再令页面缓存代际更新失败，函数返回失败，但资源标记已经改变。单独只测批量 SQL 失败无法发现此路径。 | Core `class-page-cache.php` 149–260 行。初次失败先尝试不覆盖新记录的插入，正常和降级分支复用一个事务。锁定并核对待登记记录后，资源登记、代际切换和确认共同提交。失败回滚并恢复请求内标志。损坏的空标记显示不可读取。 |
| P2 旧进度显示 | 资源被重新登记后，在工作器首次处理前，后台将旧标记的 failed、offset 7 和提供方错误套到新任务上。 | Core `class-resource-cache-worker.php` 79 行。只展示与当前资源标记匹配的进度。新标记显示 pending、offset 0，查询不修改旧游标。 |

[原版观察](evidence/red14b.txt) · [候选同夹具复测](evidence/green15.txt) · [并发读取](evidence/interleave.txt) · [读写边界](evidence/boundary.txt) · [登记故障](evidence/css-reg.txt)

以上是合成故障和时序测试，未证明生产曾发生用户数据串用、实际错误索引或永久漏处理。诊断缺口只涉及展示。未通过降低索引门槛、清空任务、停用 AI 或放宽签名规则消除差异。

## 审查对象与范围

- [GML Translate PR #3](https://github.com/hwc0212/gml-translate/pull/3) 基线 `f23a0df`，审查头 `1e06311`，其中运行代码为 `199a930`。[Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1) 基线 `63efe6b`，审查头 `0a48b3e`。两条开发分支均指向原有 PR，目标分支均为 `codex/upgrade-lock-hotfix`。读回时均无未解决的行内讨论。
- 旧版产品 [push](https://github.com/hwc0212/gml-translate/actions/runs/51231482105) 和 [PR](https://github.com/hwc0212/gml-translate/actions/runs/51231490088) 两轮均通过 PHP 7.4、8.3 和数据库检查。Core 由产品按锁检出。这些历史检查仅适用于 local.14。新版检查以 PR 当前头提交对应的 Actions 为准。
- 重点检查语言偏好、请求身份、输出缓冲、缓存 proof、公开资格、Customizer 分类、登记持久化、事务归属、到期唤醒、租约、URL 确认和诊断。跨资源重定向、人工保护、分类、队列和就绪等路径由现有数据库回归覆盖。没有将数百个历史交付文件视为新增运行代码，也没有对每个历史网站重做现场验收。

## 隔离实测

使用独立内部网络，未发布宿主端口。WordPress 7.1.4、MariaDB 10.6.28、PHP CLI 8.3.33、Web PHP 8.3.37、OpenLiteSpeed 1.9.4 与 LiteSpeed Cache 7.9.5。前台为合成主题及商品 CPT。两套站点均从最终安装包解压，分别比对 [101 个运行文件](evidence/verify.json)。Web 测试保持 AI 开启，邮件和外部请求受阻，模型相关测试用替身。隔离层在常规站记录 0 次、故障站记录 6 次非本地请求拦截。记录只写入固定的拦截标记，未留目标及调用栈，无法归因。下表的传输错误仅统计工作器正式窗口内的逐 URL 操作。

- [Core 数据库回归](evidence/full.json) 共 276 个必测场景通过，耗时 864.54 秒。测试配置出现 2 次重复定义 DISABLE_WP_CRON 的警告。产品 [38 个集成脚本及 PHP 语法检查](evidence/product.json) 通过。另有 [12 个就绪场景和 2 个附加检查](evidence/statecheck.json) 通过。首轮测试目录缺少安装包不分发的导入工具与语言源文件，补齐后重跑。新增测试先修正了 CLI 输出顺序，再做正式回归。
- [缓存安全对照](evidence/security.json) 24 步，预热后 12 类禁止共享的响应均无读写。定向读写测试 20 项、登记测试 33 项。独立进程取到旧条目后，另一个进程正常发布 CSS，旧条目仍在但本次不再复用，noindex 保留。另一次 [双进程交错](evidence/race.json) 中旧发布失败、新发布成功，旧确认不能删掉新任务。
- [五组原生设置分类](evidence/customizer.json) 每组使用 201 条合成永久重定向。两个纯 CSS 对照保持清单代际 13、回填及重定向，混合、文本、未知三组均进入代际 14。真实公开内容变化仍触发失效。定制器保存通过 WordPress changeset 草稿和发布路径驱动，浏览器用于前后台取证。
- 英文源及德、西、俄三语，覆盖四个商品、一篇文章和一个非空分类，另设原页及德语 noindex、真实关键缺译三个负向地址。27 个地址反复采样共 1215 次，正向 1080 次，负向 135 次。检查状态码、robots、canonical、hreflang、标题、描述、主区文本摘要及 JSON-LD 可解析性。每轮保存前、保存后及结束时，清单与就绪快照、译文表摘要、全局代际和回填保持一致。故意留下的两条缺译仍为两条。
- 不经 LiteSpeed 的独立回源中，20 个带语言前缀的地址首次建立缓存，后续 20/20 命中。两次 CSS 保存后重新建立并命中，均返回新样式。外层 HIT 与 GML 命中独立计数。下表基于 [逐轮复算](evidence/acceptance.json)。

| 场景 | 请求 | LiteSpeed HIT / MISS | 外层 MISS 时内部命中 | 首次采到全部为新样式 | 已确认资源 |
| --- | ---: | ---: | ---: | ---: | ---: |
| 首次保存 | 486 | 321 / 165 | 100 | 38.9 秒 | 10 |
| 再次保存 | 486 | 321 / 165 | 100 | 30.5 秒 | 10 |
| 登记失败后恢复 | 243 | 112 / 131 | 75 | 63.1 秒 | 10 |

每次保存后立即观测仍有 24/27 个地址保留旧样式，结束前均为 27/27 新样式。首次采到全新样式的时间是采样上界，无法保证所有缓存节点同步切换。初始化预热时有投递或回读失败，后续按正常流程恢复。正式窗口内工作器非 200 或传输错误共 0 条。

故障站首次登记失败后 outbox 为零，待登记标记仍在。11:26:46 到期，11:26:51 由既有定时事件补登记 10 项，11:28:32 完成确认。没有再次保存、手动清空队列或跳过版本检查。测试驱动仅派发已到期的缓存事件，未检验真实主机的 cron 唤醒。参见 [事件记录](evidence/state/d/fault-cron.json)、[待登记截图](evidence/screens/d-admin-registration.png)、[恢复截图](evidence/screens/d-admin-verified.png)、[首次发布](evidence/screens/b-css-save1-375.png)、[再次发布](evidence/screens/b-css-save2-375.png)。

## 合并与回退条件

1. 两个 PR 暂不合并。Core 提交 `28071fef359fb8ca12655baacca94555b1e70b98`，产品 vendor 与锁文件已同步 53 个源文件。[Core diff](https://github.com/hwc0212/gml-translation-core/commit/28071fef359fb8ca12655baacca94555b1e70b98) 与 [产品 diff](https://github.com/hwc0212/gml-translate/commit/f8e4ab14e974e7d3e5a0c59fbc789419da16bb6c) 分仓审阅。候选 [ZIP](gml-translate-2.11.2-rc.23-local.15.zip) 已核对入口、CRC 和运行文件。运行时仅三份 Core PHP 加插件版本头和 readme 与 local.14 不同。
2. 合并前须复核新提交对应的 PHP 7.4、8.3 和数据库 CI。未覆盖实际共享主机、持久对象缓存、第三方主题、WooCommerce、SEO 插件、边缘 CDN、高负载与正式回退。历史正文差异、迁移确认及生产积压不能由本次隔离测试判定。
3. 新增检查会增加缓存命中的代际及资格读取，动态页面可能降低命中率。DB 持续不可写或调度停摆时无法承诺自动恢复。两次持久写入均失败且同步登记失败时，候选返回失败并避免部分提交，此时没有可供后续消费的标记。旧版无标记历史任务也不会自动补办。
4. 未改表结构、内容或译文。已上线环境若将来需要回退，应先核实待登记和已登记工作，再恢复原包，复查公开访问及缓存分层。回退会恢复旧缺陷，不能撤销已投递请求。本次提交仅供开发分支审阅，未操作生产环境。


## 交付与复核

安装包 SHA-256 为 `ae5fb36920e3aaf12a84716130601fc76317624267111ac5a97791b99a22a848`。使用上一版已验证包的运行文件清单，以当前工作区文件重新打包，逐文件复核打包内容及 [锁文件](https://github.com/hwc0212/gml-translate/blob/f8e4ab14e974e7d3e5a0c59fbc789419da16bb6c/translation-core.lock.json)。本地未运行依赖 PHP 和 Git 同环境的正式发布脚本。详见 [构建比对](evidence/build.json)。

解压 [离线样本](evidence/offline-verification.zip) 后，在解压目录运行 `python3 evidence/aggregate.py` 即可复算。样本仅保留合成页面的结构化采样、事件及测试结果，省略原始 HTML 和运行环境配置。并发记录中的 at 为进程进入测试时刻，stage 为受控 SQL 开始时刻。新进程会在屏障等待旧进程进入 SQL。汇总脚本以两条 SQL 的顺序和最终保留的标记判断交错，已纠正早期按进程开始时间检查的断言，未改原始记录。

## 生产未验收项

本轮没有验证生产主机的定时唤醒、浏览器操作真实定制器发布、持久对象缓存、多节点 CDN 的样式传播或生产回退。未复测历史资源 15、17 的相关文章空格及 45 的正文差异，没有确认 59 的完整迁移和最终出队，也没有对账原 60 项任务。生产积压现状未知。外部任务达到原有重试上限时仍需另行排查。其他使用 Core 的产品未随本次同步或验收。
