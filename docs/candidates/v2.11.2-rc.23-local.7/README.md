# GML Translate 2.11.2-rc.23-local.7 / Core 0.9.36

2026-12-18 候选，尚未合并或部署。该目录仅归档验收产物，运行时仍对应 Translate `11dafca44c07801ef7b2384c7b601301c82677b5` / Core `d3a892fa058a6b84ef1c7664ad7d9226fef726fb`。后续附件提交不会改变已经安装验收的 ZIP 字节。

- [下载 WordPress 安装包](gml-translate-2.11.2-rc.23-local.7.zip) · [SHA-256](gml-translate-2.11.2-rc.23-local.7.zip.sha256)
- [详细验收报告](REPORT.md) · [截图索引](SCREENSHOTS.md) · [离线报告与图片 HTML](RESULT.html)
- [验收汇总](ACCEPTANCE_SUMMARY.json) · [最终安装包完整回归](FINAL_FULL.json) · [17 个分类场景](TAXONOMY_FINAL.json) · [Core/语法/离线校验](STATIC_RESULTS.json)
- [原生安装身份](NATIVE_INSTALLED.json) · [local.6 活跃保护升级](UPGRADE.json) · [原包 A/B 预期失败](BASELINE_COMPARE.json) · [全站 AI mock 正向对照](NATIVE_CONTROL.json)
- [Core 最小增量](gml-translation-core.diff) · [产品最小增量](gml-translate.diff) · [隔离环境](ENVIRONMENT.json) · [清理记录](CLEANUP.json)

在 NAS 隔离站原生安装本 ZIP 后，212/212 数据库场景（含分类 17 场景/914 断言）、5 阶段原生浏览器 152 断言、42 离线脚本、317 PHP 语法文件通过。99 个包内运行时文件、52 个 Core 文件逐字校验。全站 AI 与 ES/DE/RU/FR 保持开启；人工和 auto 旧记录、配置与既有队列按场景逐字比对。真实 AI/邮件传输阻断，未保护资源使用四语 mock 提供商作正向对照。

修复文章保存对已知分类及祖先清单漏通知、延迟计数后的旧版本清单、parent/slug 变化影响后代 URL，以及跨越写入/后置失效故障的旧分类渲染。沿用现有 dirty/CAS/恢复和缓存 outbox，无新 schema/平行队列，不全站重翻或降低索引门槛。

继承 local.5～local.6 的草稿首次发布与分类预登记保护、缓存签名规范化及 gettext 正常输出发现路径；本目录重点是 local.7 分类同步。旧 local.4 冻结附件保留在相邻目录。

78392388b03e3ac9725141c64271b9d2f542fb59a2fd87ca966ed8d477189ed3  `gml-translate-2.11.2-rc.23-local.7.zip`

没有生产安装、生产清单刷新、生产缓存维护、解除生产保护或真实模型验收。分类 511 和页面 11525 不处理。内部缓存 generation 会沿用既有一致性机制轮换，外部 outbox 不代表公开缓存已清；旧 complete/同计数残留不保证升级时自动修复。特殊主题衍生摘要的源身份、WooCommerce/GML SEO 宿主、真实 CDN/持久对象缓存及全部并发交错未在本轮穷举，详见报告。
