# GML Translate 2.11.2-rc.23-local.14 验收报告

2026-12-23 · NAS 隔离验收 · 北京时间（UTC+8，后台截图显示 UTC） · Core 0.9.46

**本轮通过的范围**为可共享译文页面的内部缓存建立和复用、原生 Additional CSS 首次及再次发布、单次缓存登记失败后由原工作器恢复，以及下述安全和并发对照。未访问生产或清理生产缓存。没有推送、合并、发布或上线。

## 故障复现与改动

1. **内部缓存**。在 A 站 local.13 关闭自动语言跳转时，语言检测器仍对每次带语言前缀的访问写偏好 Cookie。绕过外层缓存的两轮请求每轮都有 20 个此类响应，内部写入和命中均为 0。外层仍能返回 HIT，单看响应头容易误判。见 [独立回源对照](evidence/acceptance.json) 的 direct 部分。
2. **登记失败**。A 站让真实的批量登记 SQL 在一次 CSS 保存中失败。CSS 已保存，事件为 `custom_css_cache_error`，outbox 为 0，后续工作器读到 idle。旧路径没有为此次失败留下待登记标记。短时观测与源码共同支持这一结论，不能外推为所有缓存任务都停转。见 [旧版发布事件与后续工作器](evidence/baseline.json)。
3. **修复**。插件的 `class-language-detector.php` 仅在自动识别开启且需要设置或更改偏好时写入。相同偏好不再每次续期，原一年有效期保留。Core 的 `class-output-buffer.php` 在缓存读写两端检查请求、HTTP 200、响应头和 HTML 安全性。单条 transient 绑定本次原始 HTML 的 SHA-256 及签名模式。启用签名适配器时要求当前快照、验证 proof 并再次核对版本。无有效快照或输入变化时走正常渲染。旧字符串缓存不会直接复用。仍禁止共享带 Set-Cookie 的响应。
4. **恢复**。Core 的 `class-resource-manifest-manager.php` 仅让原生纯 CSS 分支进入 `GML_Page_Cache::register_css_change()`。先保存一条可合并、非自动加载的站点待登记记录，内容为随机标识、次数与时间，不含 CSS 或正文。锁定记录后，在事务内登记资源、更新缓存代际并按原标识确认。失败回滚并退避，首次 30 秒，后续翻倍，上限一小时。复用缓存工作器和现有唤醒机制。后到的保存不会被旧任务的失败记录或确认覆盖。没有新增独立队列。外部 URL 的租约、签名、版本校验与重试预算保持原样。
5. **后台**。Page Translation and SEO Status → External cache 会单独显示待登记、失败次数、下次可重试时间或读取异常。待处理资源计数只统计已经登记的资源。CSS 保存成功、登记完成、公开 URL 验证通过是三个可分别观察的状态。历史 last_error 也可能保留，需对照当前状态和时间。

## 环境与方法

- 已授权 NAS 内部网络，独立数据库和站点卷，无宿主公开端口。A 为原 local.13，B、C 为两个独立 local.14 样本，D 为 local.14 故障和安全样本。WordPress 7.1.4、OpenLiteSpeed 1.9.4、LiteSpeed Cache 7.9.5、站点 PHP 8.3.37、MariaDB 10.6.28。测试站使用合成 Isolated catalog 主题，未复制客户网站。AI 开关保持开启，禁用真实出站和邮件。D 捕获 6 次被拒绝的非本地请求，记录未提供请求方，不能归因为模型调用。
- 英文源、德语、西语、俄语。4 个公开 product 自定义文章类型、1 篇文章、1 个非空分类，共 24 个正常地址。另有原页 noindex 的英德两页及德语关键字段真实缺译页，共 27 个。测试译文前缀用于验证语言与保持性。未覆盖真实 WooCommerce、生产主题、第三方 SEO 插件、外部 CDN 或持久对象缓存。
- 隔离测试夹具 经 WordPress 的原生设置、changeset 草稿和发布路径触发钩子。通过 PHP 驱动真实 WordPress 保存，没有在浏览器点击定制器发布按钮。正常窗口按间隔驱动既有缓存工作器。故障窗口只派发 WordPress 已登记且到期的单次缓存事件，其他任务不运行。浏览器用于匿名前台及只读后台取证。
- 初始化阶段观察到个别外部缓存投递或回读失败，工作器在正式窗口前恢复，历史错误可能留在诊断栏。下表只统计 T0 到结束的采样。每次采样覆盖 27 个地址，实际冷热按响应头和内部钩子判定，不依赖文件名。

## 四语、冷热与 CSS

| 样本 | 采样请求 | LiteSpeed HIT / MISS | 外层 MISS 且 GML 命中 | 首次采到全部为新样式 | 已确认资源 |
|---|---:|---:|---:|---:|---:|
| B 首次 | 486 | 321 / 165 | 100 | 34.4 秒 | 10 |
| B 再次 | 486 | 321 / 165 | 100 | 29.9 秒 | 10 |
| C 首次 | 486 | 321 / 165 | 102 | 19.2 秒 | 10 |
| C 再次 | 486 | 321 / 165 | 102 | 20.1 秒 | 10 |
| D 登记故障 | 216 | 105 / 111 | 60 | 50.6 秒 | 10 |

- 正常四轮 1,944 次响应，含正常 1,728 次和负向 216 次。另计故障 216 次，总计 2,160 次。五轮保存后立即采样都还有 24/27 个旧样式，最终均为 27/27 个新样式。表中时间是保存返回后首次完整样本的观测上界，不能当作即时切换或生产时限。
- 正常资源每次均 HTTP 200、无 noindex、自指 canonical、四语及 x-default 共 5 个语言链接、单一非空标题和描述、JSON-LD 可解析。负向资源每次仍有 noindex。比对基线的标题、摘要、canonical、hreflang、robots、main 文本摘要及 JSON-LD 可解析性未发现回归。没有比较完整 JSON-LD 的每个属性。抽样无法排除两次观测间的瞬时变化。
- [独立回源](evidence/acceptance.json) 的 B 站不经 LiteSpeed，20 个带语言前缀的页面冷读各写入一次，重复访问 20/20 命中。两轮 CSS 保存后，首次回源均重新写入 20 个，重复访问均 20/20 命中并显示新标记。其余 7 个为英文源，未计入 GML 译文内部缓存。外层 HIT 不算作 GML 命中。
- 每轮比较 T0、保存后、结束三次快照。全局清单代际保持 2，清单和就绪记录、回填状态、译文全表摘要未变。翻译队列一直为 2，来自德语缺译负向样本。正常四轮每次 outbox 均为 0 → 10 → 0。内部页面缓存代际独立变化，不代表清单重建。见 [汇总](evidence/acceptance.json) 及 [离线样本](evidence/offline-verification.zip)。

## 故障、并发与安全

- D 站 10:21:06 发布时仅让批量登记 SQL 报错，发布返回后移除注入。CSS 已写入，outbox 为 0，后台待登记次数 1。10:21:34 尚未到期，没有执行。10:21:36 到期，10:21:37 事件完成一次批量补登记，outbox 变为 10，待登记标记消失。10:23:14 前后确认 10 项，outbox 为 0，状态 verified。期间无再次保存、手点重试、全站清缓存或直接删除任务。14 次到期事件共记录 120 次 HTTP 200，含投递和回读，并非 120 个不同地址。见 [调度明细](evidence/cron.json)。此次证明到期回调能恢复，未验证真实主机的系统 cron 唤醒能力。
- [两个进程交错](evidence/race.json) 时，旧进程持锁后失败，新进程成功。旧确认被拒绝，新标识保留。数据库回归另覆盖失败回滚、重试与调用方事务边界。没有对真实客户并发量做压力测试。
- [安全对照](evidence/security.json) 24 步。预热后分别加入额外 Cookie 写入、private、no-store、no-cache、购物车、会话、登录 Cookie 特征、禁止缓存常量、Authorization、nonce、验证码和 503，12 类均无缓存命中或写入。动态 HTML 变化时不复用旧内容。自动识别开启时，初选和更改各写一次偏好，同偏好不写且可命中，根路径重定向到德语，目标返回 200。
- [定向套件](evidence/regressions.json) 7 组数据库测试及 4 组纯 PHP 检查通过，包括新增 CSS 登记 22 条、同响应采集、工作器验证、代际并发、确认、清单副作用、调度、签名字段及就绪策略。测试夹具在取基线前初始化 WordPress 盐并使用有效签名样本。未运行整个仓库的所有无关套件。

## 效果截图

| 场景 | 桌面英文 | 手机德语 | 手机西语 |
|---|---|---|---|
| 首次保存，棕色 | [1280](evidence/screens/b-css-save1-1280.png) | [375](evidence/screens/b-css-save1-375.png) | [390](evidence/screens/b-css-save1-390.png) |
| 再次保存，绿色 | [1280](evidence/screens/b-css-save2-1280.png) | [375](evidence/screens/b-css-save2-375.png) | [390](evidence/screens/b-css-save2-390.png) |

[登记失败后等待重试](evidence/screens/d-admin-registration.png) · [恢复后验证通过](evidence/screens/d-admin-verified.png) · [计算样式与浏览器状态](evidence/browser.json)。俄语由 HTTP 样本覆盖。

## 交付、复核及回退

- [安装包](gml-translate-2.11.2-rc.23-local.14.zip) 522,263 字节，SHA-256 为 `20abc5645c0f4ad9bf851feb1cb6384b6ec74d20cb0d239e175af4f3073f5b4c`。local.13 对照包摘要为 `1c729bfaf3dd687bc8a1a5dad58b41bfa5d1474cbe32adb75ebb54b90baad8ec`。
- [产品源码](https://github.com/hwc0212/gml-translate/commit/199a9302cadf64f1d37aaafd5c95ff8d5077652a) 锁定 [Core 0.9.46](https://github.com/hwc0212/gml-translation-core/commit/0a48b3e0dd35ae294f565d513759c1f0891760f8)。53 个 Core 文件与 [锁文件](../../../translation-core.lock.json) 逐一匹配。公开提交沿用 GitHub 隐私邮箱，源码树与 NAS 验收时一致，锁文件位于安装包之外。[构建信息](build.json) 记录了提交和源码树标识。
- NAS 打包时末尾缺少 unzip 工具，在本地补做入口、CRC 和文件哈希复核。NAS 中 136 个 PHP 文件语法检查通过。A 对照站和 B/C/D 候选站的插件目录各 101 个文件，分别和各自安装包逐一匹配。[校验记录](evidence/verify.json)。
- 解压 [合成测试数据](evidence/offline-verification.zip) 后在解压目录运行 `python3 aggregate.py`，将输出的 acceptance.json 与 [汇总](evidence/acceptance.json) 对照。该材料只供复核，未收录环境配置、站点 HTML 或管理会话。回归记录中的 pass_lines 统计显式 PASS 行，部分脚本只输出整体结果。
- 额外成本包括计算当前 HTML 摘要、验证已签名内容和读状态。逐次变动的 HTML 命中率可能较低，未测吞吐提升。纯 CSS 仍会登记站点相关资源并轮换共享页面缓存代际。登记重试依赖可持久化的数据库记录、事务支持和可运行的 WordPress 调度。持续数据库不可写、调度一直不运行、URL 投递耗尽既有重试预算需人工排查。
- 未处理旧版已丢失且没有待登记标记的历史失败。升级本身不会自动重放这些历史保存。未做生产安装或生产回退演练。如需回退，先保存状态并确认待登记已消化，旧版不识别此标记。用原安装包替换并复查缓存、四语 URL 和 noindex 对照。回退不会撤销已发布 CSS 或已经提交的外部缓存请求。


## 生产未验收项

- 未在生产验证 CSS 首次和再次保存、目标站语言 Cookie、两层缓存命中、到期唤醒、公开 URL 确认或边缘节点的传播时间。真实主题、WooCommerce、SEO 插件及持久化对象缓存仍需联调。
- 既有站点的 Related Posts 空格、另一篇正文摘要失败、跨资源迁移最终确认和原队列逐项对账均未在本轮验证。不据此宣称历史任务完成或与本次登记失败同因。
- 本轮未在生产改内容、启停 AI、触发重试、清缓存或部署。其他 Core 使用方未同步验收。
