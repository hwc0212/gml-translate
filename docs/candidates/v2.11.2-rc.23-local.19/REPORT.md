# GML Translate 与 Core 合并前复审

2026-12-26 · GML Translate 2.11.2-rc.23-local.18 与 Core 0.9.49 · 开发候选 local.19 与 0.9.50

**local.18 复审发现四项问题，local.19 已完成本地修复和隔离验收，生产尚未验收。** 本次涉及显式请求重复派发风险、旧重试样本恢复、普通队列与暂停样本的隔离、编号引用缺失校验。另修正了 CSS 登记测试的窗口假设。建议先审 Core，再审插件。保留两个 PR 供审查，暂不合并或部署。

以下远端快照与检查链接记录的是复审时的 local.18 基线。local.19 推送后的 CI 见 [产品 PR 检查](https://github.com/hwc0212/gml-translate/pull/3/checks)。验收证据包内保留两份原始增量 diff。公开版报告略去生产站点标识。

## 代码与证据边界

| 仓库 | 远端审查基线 | 开发候选 |
|---|---|---|
| [GML Translate PR #3](https://github.com/hwc0212/gml-translate/pull/3) | `6dec5f892b33`，58 个提交，818 个变动文件，运行时代码在 `85910c1ed2d3` | `a010e563ac82`，11 个文件 |
| [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1) | `77aa3baeb85d`，49 个提交，87 个变动文件 | `58fa769dfffd`，13 个文件 |

基线分支均为 `codex/upgrade-lock-hotfix`。本地审查开始和结束时远端头部一致，两个 PR 都处于开放状态。产品的 [PR 检查](https://github.com/hwc0212/gml-translate/actions/runs/51883763149) 和 [分支检查](https://github.com/hwc0212/gml-translate/actions/runs/51883758805) 成功，均覆盖 local.18。Core 同一提交未看到独立的两类运行记录，产品检查使用锁文件。已按执行路径检查本次差异、关键共享代码和既有回归用例。未逐字审查 PR 内所有历史文档、截图和旧 ZIP。

[审查快照](evidence/pr.json) · [结束时复核](evidence/remote-recheck.json) · [本地提交](evidence/commits.json) · [产品 diff](https://github.com/hwc0212/gml-translate/compare/6dec5f892b3379e593e6ecb9aadc21f6567e7bf5...a010e563ac82e4bbf373e33765657846acd2a0a7) · [Core diff](https://github.com/hwc0212/gml-translation-core/compare/77aa3baeb85dc1114e549325571b3108d57a063e...58fa769dfffde993c6f6fd7ae2adac78372b8405)

## 发现与修复

### 一、高影响。模型返回时过期，数据库写入失败后重复派发

用同一脚本分别加载三个真实安装包。第一次模拟调用返回前使请求过期，注入队列写失败，第二轮撤销故障。local.17、local.18 均出现显式任务 failed、队列 completed，目标项两次发给模拟接口，产生了译文。local.19 只派发一次，第二轮结案为 failed，目标没有译文写入。未证明生产发生过重复扣费。

Core `class-manual-translation.php` 的 `accept_result()` 原先先改变显式任务状态，随后工作器另写队列。只成功前一步会让遗留的 processing 行被恢复到普通队列。现复用 `retire_request()`，按原请求比对，将任务和对应队列行一起处理。写入故障期间保留原限制，下一次持锁处理先检查过期状态。

另做了有其他普通任务的对照。最初只统计进程总调用数会误判重复。按目标文本分开记录后，旧版第二批同时含过期项及普通项，候选第二批仅含普通项。无其他任务时，候选没有第二次调用。[三版逐项结果](evidence/target-matrix.json) 中 dispatches 每行依次表示有没有目标、有没有普通项、该次文本数。

### 二、高影响。旧样本仍占用名额，暂停范围可能被误改

local.18 对新登记的失败项增加了当前源语筛选。此前遗留的样本仍由只看目标语言的旧逻辑判断。场景为当前英文源、意大利语目标，同一段文本另有更高优先级的旧法语源失败行。local.17 选中法语行，暂停后在同一数据库中升级。local.18 显示有效、返回恢复成功并解除全局暂停。工作器正确拒绝了错源，旧行仍 pending，名额仍在，新样本选中数为零。混合源样本还可能只执行有效子集。

- `class-translation-queue-scope.php` 的 `sample_ids()`、`sample_status()` 和 `class-translation-queue-processor.php` 共用最多 25 个 ID 的判断。兼容标准数字字符串，拒绝重复、越界、数组嵌套或会被整数转换误读的 ID。检查未完成行的源语、启用的本地目标语、尝试数和缺行。允许已在执行的样本继续处理仍存在的已批准有效行。暂停后缺行须复核，缺行不能直接恢复。普通选择仍排除样本 ID。
- `class-translation-editor.php` 从登记传递快照到恢复。管理员表单也绑定快照。`class-translation-controls.php` 的 `change_sample()` 复用工作器租约、权限、nonce、事务和行锁，再次校验配置、行状态和快照。普通开关写入失败不能解除全局暂停。故障注入覆盖读取、更新、删除标记和提交失败。旧样本没有普通队列开关时，保留其默认仅处理样本的范围。
- `admin/class-admin-settings.php` 显示可读原因和未完成数量。旧样本没有自动清理。管理员可明确释放能可靠读取的受阻样本。它将样本内**全部未完成项**退回 Failed，包括仍有效的部分。保留既有错误、尝试数、已完成记录和译文。只解除样本标记并刷新相关统计，不启动 AI、不自动重试、不调整全站 AI 配置。原本运行的普通队列可继续。
- 损坏或超过 25 项的 ID 列表、读取失败均不允许猜测修复。另有活动显式任务涉及相同行、租约占用、数据已变或事务条件不足时拒绝执行。需要核对存储或待相关任务结束后重新加载。未做自动批量迁移。

[旧版本复现](evidence/old.json) · [直接升级](evidence/direct.json) · [经 local.18 升级与双进程竞争](evidence/barrier.json) · [有效历史样本](evidence/valid.txt)

### 三、高影响。普通调用失败会错改暂停样本

用一个暂停样本和一个独立的普通项触发模拟接口配置错误。三个版本的调用内容都只有普通项。local.17 和 local.18 把未发送的暂停行改为 failed、尝试数 3。local.19 原样保留 pending、尝试数 0，配置错误仍触发安全暂停。现在只处理与本次失败派发相交的活动样本，单项回退只涉及实际失败行。[对照](evidence/paused.json)

### 四、中等影响。编号引用全部丢失仍被接受

原文含 `[7]`，模拟返回不含任何编号。原检查只在目标仍有编号时执行。local.17、local.18 的 Gemini 和 DeepSeek 模拟均接受了丢失编号的输出。候选在 `class-translation-ai-client.php` 双向比较方括号数字序列，两种模拟均拒绝并返回 `incomplete_response`。保留合法前导编号、法语空格及格式占位符。此规则仍会拒绝模型重排引用，可能需要人工审核。未衡量真实模型误拒率。

以上判断来自隔离复现。前三版对照说明几项缺口在 local.17 已存在，不能全部归因为 local.18 引入。本轮没有证据证明新的语言路由或公开缓存功能回归。

### 五、测试修正。CSS 登记与诊断窗口

原测试默认最新登记必在前 20 条。先合成 25 个页面后，第 26 项已登记却超出窗口，测试失败。另一种顺序中，工作器测试会重建清单，保留的历史登记可能没有当前资源，前 20 条也可能都没有有效清单 ID。修正后的测试直接验证新页面令牌，再用诊断窗口第一项的登记键定位游标，验证新令牌不继承旧进度，结束时恢复测试用游标。没有扩大诊断上限或改变缓存运行代码。

[原失败记录](evidence/css-prior.txt) · [超过窗口复测](evidence/css-verified-cssload.txt) · [小样本](evidence/css-verified-cssempty.txt) · [最终顺序复测](evidence/focused.json)

## 验收与覆盖范围

环境为 NAS 内网隔离容器，WordPress 7.2、PHP 8.3.33、MariaDB 10.6.28。数据均为合成夹具。模拟提供商或 WordPress HTTP 拦截器的调用数会变化，真实提供商出站为零。未连接生产数据库、生产缓存或生产后台。

| 验证 | 实际结果 |
|---|---|
| [完整数据库套件](evidence/end.json) | 279 个必跑场景完成，317 个启动标记含子进程，3,063 行 PASS。无 PHP Warning 或 Fatal。包括四语人工保护、就绪、并发、缓存、卸载以及 [37 个重定向和 25 个分类场景](evidence/end-detail.json) |
| [最终 ZIP 17 个专项脚本](evidence/focused.json) | 每个都有 WordPress 启动标记，退出码均为 0。覆盖旧样本、显式请求、预算、恢复、缓存读写故障、纯 CSS、跨资源与永久重定向。[逐项输出](evidence/subset-final19.txt) |
| [状态专项](evidence/statecheck.json) | 12 个状态场景及 2 个额外场景通过 |
| [产品集成和 PHP 语法](evidence/product-exact.json) | 40 个集成脚本退出码均为 0，两个源码树合计 334 个 PHP 文件语法通过。[4 个 JS 文件](evidence/js.json)语法通过 |
| [Chrome 离线回归](evidence/browser.json) | 2,164 个导航检查、20 个图库链接检查通过。覆盖站点根目录、子目录和动态 DOM。两个样本提示均校验按钮。使用产品测试夹具的 JS 和期望值，经 Node Playwright 运行 |
| 双进程竞争 | 释放和恢复分别在已持租约时插入第二个 PHP 进程，均得到 sample_busy，额外选择为零。管理员重新批准后仅有一次英文至意大利语模拟调用，后续轮次无重复 |

以上测试有重叠。完整套件运行时的 Core 与最终候选运行代码一致。启动时核对的 343 个文件中，最终有两份文件变化，分别为后台提示文字和 CSS 测试脚本。[差异范围](evidence/full-delta.json) 记录了这一点。最终 ZIP 另做 17 项、旧包升级、并发和后台提示复核。没有把 279 项表述为最终 ZIP 的逐字重跑。截图使用隔离站真实后台通知片段，去掉隐藏字段值后以 WP 样式离线渲染。表单执行通过隔离 PHP 处理器测试，未登录生产浏览器。

[受阻样本提示](evidence/sample-blocked.png) · [有效样本提示](evidence/sample-ready.png)

## 安装包、操作和合并建议

- 测试包为 `gml-translate-2.11.2-rc.23-local.19.zip`。SHA-256 为 `3f45c36da5815758dbcdefabb274410e3a33055403aa3cebdfcb716547c3f2c5`。首次打包因测试挂载权限为 000 被原保护拒绝。在专用临时构建副本内把目录和文件分别设为 0755、0644，重新运行原打包脚本。未改宿主网站权限。最终 101 个文件与本地产品提交逐字一致，相对 local.18 无增删，9 个文件变更，CRC 和权限核对通过。
- Core 运行时提交为 `11844c92f64c`，其后两个提交仅优化 CSS 测试。正式同步工具最终锁到 `58fa769dfffd`。[锁文件](evidence/core-lock.json) 中 53 个文件与 Core、产品 vendor、ZIP 均逐字核对。锁文件和测试不进入安装包。[最终校验](evidence/package-final.txt) · [安装包清单摘要](evidence/package.json)

## 历史重试样本的恢复

升级不自动清除旧样本。以下操作仅在获准后执行。

1. 在 GML → Translations 刷新旧标签页，核对源语言、启用的本地目标语言、受阻原因及未完成数量。先核实语言配置的变更意图，避免为了执行旧样本改动全站配置。
2. **有效的暂停样本**在确认范围并获准调用 AI 后可选 `Resume Sample`。若原配置经授权恢复，须先重新加载并确认样本有效。
3. **显示 Limited retry blocked** 且确需放弃本批剩余工作时，选 `Release blocked sample without AI`。这会将样本内全部未完成项（含仍有效的项）退回 Failed，保留已有错误、尝试次数、已完成记录和人工译文。核对普通队列沿用原有状态。释放本身不启动 AI，已运行的普通任务可继续。重新按语言选取最多 25 条重试需另行批准，可能产生费用。
4. 遇到工作器占用、显式请求在途、快照冲突或提交结果不明，先只读复核并刷新。列表损坏、重复、超过 25 条、数据库不可读或事务条件不足时，停止操作并核对数据与存储。禁止强制释放或手工删除标记。

## 待验收项与恢复边界

- 共享 Core 的其他消费端、持久对象缓存、长期低访问量 Cron、非 InnoDB 存储、真实模型与历史 HTTP 400、站点主题、LiteSpeed、CDN 未验收。历史 AJAX 致命错误的现场触发原因仍未证实。未处理指定分类、页面和异常源文引用。三篇文章的正文差异、永久重定向资源的最终确认和原有 60 项缓存任务是否全部出队仍缺生产证据。
- 未改动生产。经批准测试前应保存插件、样本 ID、队列行、配置、相关译文及数据库一致性备份。回退插件版本无法撤销样本释放、已写入的译文或已发出的请求。结果不明时先只读核对，不直接重复执行或覆盖并发变更。

[复现步骤](REPLAY.md) · [测试环境回收](evidence/cleanup.json)
