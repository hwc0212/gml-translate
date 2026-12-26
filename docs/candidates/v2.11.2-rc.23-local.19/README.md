# GML Translate 2.11.2-rc.23-local.19 · Core 0.9.50

开发分支候选，供审查和隔离测试。未合并或部署。

- [WordPress 插件安装包](gml-translate-2.11.2-rc.23-local.19.zip) · [安装包 SHA-256](gml-translate-2.11.2-rc.23-local.19.zip.sha256)
- [全面审查报告](REPORT.md) · [复现步骤](REPLAY.md) · [验收证据包](gml-local19-review-evidence.zip) · [目录文件校验清单](SHA256SUMS.txt)
- [产品运行代码](https://github.com/hwc0212/gml-translate/commit/a010e563ac82e4bbf373e33765657846acd2a0a7) · [锁定的 Core](https://github.com/hwc0212/gml-translation-core/commit/58fa769dfffde993c6f6fd7ae2adac78372b8405) · [上一版材料](../v2.11.2-rc.23-local.18/)

仅安装以 `gml-translate-` 开头的插件 ZIP。证据 ZIP 包含脱敏报告、两份差异、离线夹具与结果。解压后用 `sha256sum -c EVIDENCE-SHA256SUMS` 核对包内文件。包内 `SHA256SUMS` 对应另附的插件安装包。网页展示的 subset-final19.txt 仅去除两行末尾空格，证据包保留原始输出。测试库仅限可丢弃的隔离环境。

## 历史重试样本

在 GML → Translations 刷新旧页面并核对语言与数量。升级不会自动清除样本。[完整恢复步骤与生产未验收项](REPORT.md#历史重试样本的恢复)列出冲突和数据库错误时的停止条件。

**受阻样本**只有在明确放弃整批剩余工作后才释放。全部未完成项都会退回 Failed，包括有效项。释放不启动 AI 或恢复普通队列，原已运行的普通工作仍可继续。

![受阻样本和不调用 AI 的释放操作](evidence/sample-blocked.png)

**有效的暂停样本**可在确认范围并获准调用 AI 后恢复，可能产生费用。

![可恢复的已暂停样本](evidence/sample-ready.png)

图片由隔离 WordPress 后台提示片段脱敏后在 Chrome 离线渲染。表单行为通过隔离 PHP 处理器验证。生产未验收。
