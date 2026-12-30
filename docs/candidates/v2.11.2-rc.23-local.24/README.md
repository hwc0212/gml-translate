# GML Translate 2.11.2-rc.23-local.24 · Core 0.9.55

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.24.zip) · [全面审查报告](REVIEW.md) · [可下载的验收证据](GML-local24-review-evidence.zip) · [校验清单](SHA256SUMS.txt)

安装包已内置 Core，只供隔离验证。SHA-256 为 `d31fb6cc08b9d23486aa1a934651c38dcb6c7434e2c3e6d8ae3654a3350aa8ff`。验收证据 ZIP 不能用来安装插件。

![两个安装包的关联文章和链接译文对照](comparison.png)

- [产品源码](https://github.com/hwc0212/gml-translate/commit/db310d0e958b513472ab6ec1442edcec6eefdaab) 与 [Core 源码](https://github.com/hwc0212/gml-translation-core/commit/68341743ade30750e9cbfc963ca130af534f40fe) 分别对应 101 个包内文件和 53 个锁定文件，见[逐文件校验](evidence/source-map.json)。
- 在本目录执行 `sha256sum -c SHA256SUMS.txt`。也可单独解压证据 ZIP，执行 `python3 verify.py` 复核已记录的隔离结果，无需联网。脚本不会重新运行 WordPress 或浏览器。
- [检查摘要](evidence/AUDIT.txt) · [六语迁移](evidence/migrate.json) · [共享资产](evidence/extra.json) · [并发](evidence/concurrency.txt) · [兄弟语言](evidence/siblings.txt)。推送前的 PR 和 CI 快照仅用于核查当时的审查基线。旧包错误样本按原意保留，环境路径已脱敏。
- 本目录对应开发分支候选。真实外部缓存、历史任务出队和生产多语言迁移未验收，未部署。
