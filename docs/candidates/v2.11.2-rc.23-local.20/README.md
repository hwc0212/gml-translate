# GML Translate 2.11.2-rc.23-local.20 · Core 0.9.51

仅供开发分支审查与隔离测试。生产未验收，暂不合并、发布或部署。

- [WordPress 安装包](gml-translate-2.11.2-rc.23-local.20.zip) · [安装包 SHA-256](gml-translate-2.11.2-rc.23-local.20.zip.sha256)
- [全面审查报告](REPORT.md) · [验收证据 ZIP](GML-local.20-premerge-review.zip) · [复现步骤](REPLAY.md) · [本目录校验清单](SHA256SUMS.txt)
- [产品代码](https://github.com/hwc0212/gml-translate/commit/b7f2f294610e2f715ebd104f8a5bc9b70a4115a4) · [Core 代码](https://github.com/hwc0212/gml-translation-core/commit/a75f577b9f418641557d6230a841e1dd0f8da7c6) · [前版材料](../v2.11.2-rc.23-local.19/)

只安装以 `gml-translate-` 开头的 ZIP。证据包保留推送前的原始审查报告、差异、夹具、截图和结果。解压后运行 `sha256sum -c EVIDENCE-SHA256SUMS`。其中 `SHA256SUMS` 对应单独提供的插件安装包。网页报告补充了 GitHub 链接。网页展示的 zip-explicit-integrity.txt 和 zip-worker-integrity.txt 各去掉一行行尾空格。

## 旧样本与并发保护

先刷新 Translations 页面，核实当前批次、源语、本地目标及剩余项。[处理方法和回滚限制](REPORT.md#历史样本处理与回滚)说明可恢复、需复核和必须停止的情况。旧标签页的操作不能控制重新登记的新批次。

**受阻样本**仅在明确放弃整批剩余任务后释放。全部未完成项退回 Failed，保留已完成记录、尝试数和译文。释放本身不启动 AI。

![受阻样本](evidence/sample-blocked.png)

**有效的暂停样本**经授权后可恢复，可能产生 AI 费用。

![有效的暂停样本](evidence/sample-ready.png)

两张图来自脱敏的隔离 WordPress 提示片段，在 Chrome 离线渲染。实际提交由隔离 PHP 处理器验证。核对[同时释放和恢复时的竞争](evidence/barrier.json)、[四语并发保护](evidence/cross-final.txt)与[最终包专项](evidence/focused.json)。遇到 `manual_interrupted` 先核对译文和提供商记录，再决定是否重试。
