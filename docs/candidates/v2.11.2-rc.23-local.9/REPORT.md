# GML local.9：跨资源永久跳转缓存消费者修复与隔离验收

日期：2026-12-21。结论：**跨资源 301 消费者缺口已复现并完成本地修复；最终安装包隔离验收通过。验收时未推送；合并、上线和生产数据操作均未执行。** 正文摘要差异仍待网站侧提供配对输入；A081 人工保存冲突只做了独立调查，未修改保存校验。

## 版本、基线和交付物

| 项目 | 身份 |
| --- | --- |
| 修复前产品 | 2.11.2-rc.23-local.8 / 84b88ccdd01c3dcf90e82eb73e8bc868b7c0ebfc |
| 修复前 Core | 0.9.37 / 41d7b94326810022cc9b0e42fd0a717f774710a7 |
| 本地候选产品 | **2.11.2-rc.23-local.9** / b21643756a1c2f3c3809a5183f427b1334e62d91 |
| 本地候选 Core | **0.9.38** / bfc5812c7578c9508430f7a429356595d75d5970 |
| 产品开发分支 | codex/2.11.2-rc.5-review |
| Core 开发分支 | codex/0.9.17-review |
| 安装包 | [gml-translate-2.11.2-rc.23-local.9.zip](gml-translate-2.11.2-rc.23-local.9.zip)，499,047 字节 |
| ZIP SHA-256 | 49386eafabe10fac300fff1236b7278f20f3a8a4039fcfb93208238c03d099ac |

下述验收完成时只有本地提交。后续 GitHub 开发分支交付见 [交付说明](README.md)。Core 锁文件和产品 vendor 已同步；最终 ZIP 的 99 个运行文件、其中 52 个 Core 文件，均由安装后的实际文件逐项核验。本报告不预告新 HEAD 的 CI 结果；GitHub CI 以本轮交付评论及实际运行记录为准。未同步其他 Core 消费产品。

- [最小运行时 diff](MINIMAL_RUNTIME.diff)：产品适配器 1 个文件、Core 2 个文件，不重复列 vendor。
- [Core 完整增量](gml-translation-core.diff) / [产品完整增量](gml-translate.diff)：含版本、测试、文档、锁和 vendor。
- [文件与包清单](PACKAGE.json)、[Git 身份](GIT_FINAL.json)、[未改动保护逻辑核对](PROTECTED_INVARIANTS.json)。
- [效果截图](SCREENSHOTS.md) / [图文预览](RESULT.html)。

## 已证明的缺口与调用链

隔离资源为合成分类及独立页面。清单已记录当前有效的同源 permanent_redirect，但 local.8 的 LiteSpeed 消费者仍把源 URL 的公开 301 当作失败，无法把它与另一个资源的可信目标快照关联。旧版在真实 OLS 上达到六次重试后的有界失败；这与独立新场景在旧版失败的对照一致。证据：[MIGRATION_BASELINE.json](MIGRATION_BASELINE.json)、[旧版新测试](evidence/BASELINE_NEW_TEST.json)。

这证明消费者缺口，不证明生产那条跳转规则由谁创建或是否符合站点意图。生产 PHP 字节身份和重定向规则来源未取证；没有重跑生产检查。

实际链路：既有资源缓存 outbox → `GML_Resource_Cache_Worker::run()` → `gml_resource_cluster_cache_version` → `GML_LiteSpeed_Cache_Adapter::consume()` → `migration()` / `verify_migration()` → 原 `GML_Cache_Proof::verify()` → 带可选短事务 guard 的 `GML_Page_Cache::acknowledge_cluster()`。

源码位置：产品 `includes/class-litespeed-cache-adapter.php:149`（迁移身份）、`:225`（公开 GET）、`:231`（目标核验）、`:261`（消费者）；Core `src/class-resource-cache-worker.php:135`（版本）、`:194`（出队 guard）、`src/class-page-cache.php:182`（确认事务）。

## 最小实现和安全边界

1. 只消费现有清单中**当前版本**、同源、可信的永久跳转关系。检查源资源 URL、源修订、global generation、清单状态、已记录链及关系指纹；不凭响应 Location 创建关系。链最多三跳，逐跳必须为 301/308，目标必须匹配已记录语言路径。
2. 目标必须是独立登记且当前可用的资源。终点需要 HTTP 200，并通过原有 HMAC、当前渲染版本/快照、语言、canonical、robots 和正文等字段校验。源 200 回退、临时跳转、站外、循环、多余跳转、无签名或旧目标均拒绝。
3. 源关系及目标快照共同组成 worker 版本。目标译文/修订/配置改变会丢弃已完成的旧语言进度。HTTP 后再核对版本，不能把 EN 的旧成功沿用到后续四语。
4. 最终确认时先锁源/目标 manifest URL 族，再锁 epoch、dirty、配置行，**在锁定读取之后**建立一致性读取，避免等待并发写入后仍沿用旧 InnoDB 快照。重新读取关系并续租 worker，版本不符、失锁或 SQL/commit 失败都保留 outbox。锁内无 HTTP；不嵌套或提交调用方已有事务。
5. 确认失败复用原 cursor 的有界重试，最多六次；显式缓存 Retry 才复位确认计数。不增加任务系统、公共接口或数据库结构。

原签名与正文算法、人工译文仅填空/CAS、局部 AI 保护、公开资格及索引门槛均未修改。`PROTECTED_INVARIANTS.json` 记录关键文件与 local.8 的逐字节相同证明。没有强制 verified/index、全站重译或全站 Purge。

## 最终安装包验收

运行位置仅为授权 NAS 的本任务内网容器，使用合成内容与独立数据库。全站 AI 保持开启，目标语言 ES/DE/RU/FR；实际供应商出站被阻断，无付费调用、真实邮件或询盘。未在本机 WSL 运行 WordPress/PHP 容器。

环境：[ENVIRONMENT.json](ENVIRONMENT.json)。WordPress 7.1.4，MariaDB 10.6.28；数据库回归 PHP 8.3.33；原生公开链路 OLS 1.9.4 / PHP 8.3.37 / LiteSpeed Cache 7.9.4。无主机公开端口，Docker 内部网络；没有生产数据库、凭据或内容拷贝。

| 层级 | 实际结果 | 证据 |
| --- | --- | --- |
| 最终 ZIP 全数据库回归 | **257/257 场景**，退出 0，stderr 空；独立 WP/DB，运行源码无覆盖 | [FINAL_FULL.json](FINAL_FULL.json) |
| 新增跨资源子集 | **37 场景 / 1,156 断言**；是上述 257 的子集，不能相加 | [CROSS_RESOURCE_FINAL.json](CROSS_RESOURCE_FINAL.json) |
| 静态/离线 | 318 个 PHP 文件语法、42 个离线脚本通过；Core 锁一致 | [STATIC_RESULTS.json](STATIC_RESULTS.json) |
| 原生升级及真实 LiteSpeed | **52 项通过**；原生 Plugin_Upgrader 安装最终 ZIP，真实签名 admin-ajax 清理请求、普通匿名 HTTP 和真实 LS HIT | [NATIVE_FINAL.json](NATIVE_FINAL.json) |
| 浏览器 | **22 项通过**，JavaScript 异常 0；后台安装身份、pending=0、保护仍 Active、EN+四语原 URL 跳至正确目标 | [BROWSER_FINAL.json](BROWSER_FINAL.json) |
| A081 补充调查 | 13 场景 / 136 断言通过；独立报告，未改保存代码 | [A081 报告](a081/REPORT.md) |

37 场景包括有效 301/308、多跳、缺失/错误/过期关系、global 与源修订变化、站外/循环/临时/多余跳转、源 200、目标 404/500、语言/canonical/robots 错配、无凭据/错误签名/旧快照/正文变化，以及合法 noindex 目标的政策保留。另覆盖源/目标/关系在 HTTP 期间变化、四语进度重置、独立 PHP 写者和锁等待、worker lease 丢失、SQL/commit 故障、六次停重试及显式恢复、原生人工预备和既有人工译文保留。

原生升级中特意先把 local.8 的五语目标页预热为真实 LS HIT。升级后源任务正确拒绝旧目标 `old_render_version`，未伪造成功。随后测试夹具**单独安排目标资源自己的缓存维护**；目标有当前公开凭据后，源任务才继续。首个语言验证后再通过原生编辑保存德国人工译文，旧语言进度被丢弃；重验后源/目标两个 outbox 均出队、pending=0，翻译队列 0，v2 人工保护仍 Active，AI 仍 ON。五语目标均 HTTP 200、自指 canonical、6 条 hreflang，索引政策保持。

worker 在隔离 CLI cron 上下文调用现有类；清理请求和匿名读取走真实 HTTP。未修改全站 cron 选项，也未运行所有无关 AI/cron 作业。因此这是组件与公开链路端到端验收，不能写成生产计时器或全部站点业务已验收。

最后一项可能是 XML sitemap 核验，`last_result.scope` 为 `anonymous_dynamic_sitemap`；此前各 HTML 记录才是 `anonymous_permanent_redirect_to_resource`。`last_error` 保留测试中旧目标被拒的历史记录，并非 pending=0 后仍失败；未为美化后台而删除历史。

## 副作用、性能和兼容性

公开 HTTP 复用无 cookie、固定公共 UA、无缓存绕过头的安全读取；每个记录链共享约 3 秒预算，最多三跳，继承原响应体上限。锁仅用于最后确认，增加有限的源/目标 manifest 和 option 行读取；常规资源没有迁移版本时保留原 cursor 身份和无事务确认路径。未做大型站点吞吐基准，短锁仍可能等待并失败关闭，不能承诺零延迟。

内部缓存仍采用原一致性策略；外部适配器仍按资源标签/当前历史 URL 提交请求。**本修复不会替目标页自动 Purge，也不能代表所有 CDN 边缘、私有缓存或不同 cookie/设备变体已更新。** 旧目标必须先通过它自身的获准缓存维护，否则源任务保留失败。没有关闭一致性保护以追求零缓存副作用。

仅 canonical URL 哈希与已存 destination 完全对应的现有关系可消费；含显式默认端口或其他非 canonical 存储形式而哈希不符时保持 unresolved，不自动改 URL/关系。目标资源不能解析、不可用、正在更新或无法签名时也保持原门禁。PHP 7.4 新 CI、更多第三方 SEO/缓存组合、物理数据库中断与所有并发交错尚未穷尽。新增代码未要求 WooCommerce。

## 尚未解决与生产验收前提

- 现场五条 EN URL 的正文摘要差异没有获得两个可比较 HTML 输入，根因未确定。`class-cache-proof.php` 与正文规范化原样保留；local.9 不承诺修复 `body_digest` 不符。
- 生产永久跳转意图、来源及逐字节插件身份需要网站侧独立确认。不能据合成分类→页面场景直接改生产任何生产分类、页面或其他资源。
- A081 同源文/目标空值仍可能遇到保守共享 epoch 冲突。本包没有移除该校验，详见独立报告。

后续若另行批准生产操作，先核对包 SHA、真实安装文件/版本、当前可信迁移关系及目标快照，备份插件和相关 outbox 状态，保留 AI/保护/语言/门槛配置。只对明确批准的源/目标走既有单资源缓存维护和有界 Retry；对照匿名五语原 URL→目标、HTTP、canonical/robots/hreflang、目标签名及当前版本，以及 outbox token 和当前/历史错误。遇到旧目标、正文差异或版本冲突立即保留任务，先取证，不全站清理、不强制出队。

回滚：正常恢复先前 local.8 插件 ZIP（本轮无 schema 变更），保留所有 TM/人工保护/业务数据，不执行卸载或清库。local.8 对跨资源 301 会恢复保守失败。已提交的外部清理请求不可撤销；整个源/目标 HTTP、WordPress 写入和多语言就绪不是一个可原子回滚事务。短确认事务只保护自身 outbox 删除及相关数据库操作，不承诺恢复已过期远端缓存。

## 测试过程中的夹具修正和证据保留

原生流程首轮已经成功完成，但最后的 Python 检查把成功后 PHP 序列化的空 cursor `[]` 当成字典；随后仅用只读终检完成 52 项汇总，没有重跑升级、清空 outbox 或覆盖运行文件。保留 [首轮原始记录](NATIVE_FIXTURE_FIRST.json) 和 `native-finalize.py`。

源码阶段另修正合成站 `blog_public`、重复使用的人工候选、重叠测试 runner 的夹具问题；重叠结果明确作废，添加单 runner 互斥。源码 overlay 的试验结果不替代最终 ZIP 验收。早期记录保留于内部验收归档，未算作产品缺陷或最终通过数量。公开附件只收录必要的合成验收证据。

复现设施位于 Core 提交的 `tests/database/cross-resource-cache-redirect.php` 和既有 `tests/database/run.sh`；A081 夹具见 `a081/harness/audit.php`。NAS 编排和内部连接脚本不上传；本目录是脱敏证据副本，不是可直接用于生产的运行指令。

交付状态：**现场既有观察不是当前重查；隔离复现和本地修复通过；生产未部署。** 安装包仅供审阅及另行授权的测试，不自动发布。

## 收尾核对

[最终校验](FINAL_VERIFICATION.json) 再次确认 ZIP CRC/SHA、99 个运行文件及 52 个 Core 文件、两个本地 Git 工作区干净。测试凭据未收录，命中的格式串是继承夹具中含 fixture 的 29 字符无效占位符。[清理记录](CLEANUP.json) 确认只删除本任务 6 个临时容器、2 个临时卷及内部网络，并移除数据库/UI 认证文件；未执行 Finish 或操作其他测试项目。截图与合成证据已保留。
