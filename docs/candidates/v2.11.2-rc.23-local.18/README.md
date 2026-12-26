# GML Translate 2.11.2-rc.23-local.18 · Core 0.9.49

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.18.zip) · [全面审查报告](REPORT.md) · [验收证据与两份 Git 差异](gml-local18-review-evidence.zip) · [校验清单](SHA256SUMS.txt)

本候选供代码审查及隔离验证。只有 `gml-translate-2.11.2-rc.23-local.18.zip` 可用于 WordPress 安装。未合并，未部署，生产尚未验收。

## 交付核对

- [产品源码 85910c1](https://github.com/hwc0212/gml-translate/commit/85910c1ed2d3b464f09a1cd435f127facde09f4f) 的锁文件指向 [Core 77aa3ba](https://github.com/hwc0212/gml-translation-core/commit/77aa3baeb85dc1114e549325571b3108d57a063e)。[本轮包差异](evidence/package-delta.json)记录 101 个安装文件中的 10 个变动，53 个 Core 文件已逐一核对。
- 下载整个目录后执行 `sha256sum -c SHA256SUMS.txt`。仅下载插件时，可使用同名的 `.zip.sha256` 文件。验收证据 ZIP 解压后可运行 `sha256sum -c REVIEW-SHA256SUMS.txt`。
- 公开报告已隐去生产站名与资源编号，更新了交付阶段说明。证据包保留原始测试结果和两份 Git diff，并附 CLI 测试夹具与[复现说明](REPLAY.md)。只在可丢弃的独立测试库运行夹具。[PR 基线](evidence/pr-baseline.json)记录审查开始时的 local.17 提交及当时的 CI。候选的最新远端检查见 [产品 PR #3](https://github.com/hwc0212/gml-translate/pull/3) 和 [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1)。

## 验收边界

三版实包对照定位到 local.17 的旧源语重试占位问题。新增故障测试的旧包结果见[失败记录](evidence/zip-baseline.json)，候选结果见[安装包复测](evidence/zip-focus.json)。另有[双进程验证](evidence/barrier.json)、[升级验证](evidence/upgrade.json)及[完整回归](evidence/end.json)。真实外部缓存、历史任务和生产站点仍待单独验收。
