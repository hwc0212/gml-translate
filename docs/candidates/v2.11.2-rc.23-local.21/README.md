# GML Translate 2.11.2-rc.23-local.21 · Core 0.9.52

**开发分支审查候选，生产未验收。** 请勿在生产站安装。两个 PR 暂不合并或部署。

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.21.zip) · [安装包 SHA-256](gml-translate-2.11.2-rc.23-local.21.zip.sha256) · [全面审查报告](REPORT.md) · [验收证据 ZIP](GML-local.21-premerge-review.zip) · [复核方法](REPLAY.md) · [目录校验清单](SHA256SUMS.txt)

安装包已包含 Core。仅将以 `gml-translate-` 开头的 ZIP 用于隔离安装。证据包内保留推送前的原始报告、两仓增量 diff、测试夹具和日志。解压到空目录后可用 `sha256sum -c EVIDENCE-SHA256SUMS` 核验。网页报告标注了推送前的时间边界，网页上两份 integrity 日志仅去除了行末空格。完整证据包及安装包与隔离验收原件的 SHA-256 一致。

[产品提交](https://github.com/hwc0212/gml-translate/commit/a07207c3f853a76258049fe79e7ce374c92cb24c) · [Core 提交](https://github.com/hwc0212/gml-translation-core/commit/240e983373a646196a8e91c80a5b2c38ea92bc7c) · [产品 PR #3](https://github.com/hwc0212/gml-translate/pull/3) · [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1) · [上一轮材料](../v2.11.2-rc.23-local.20/)

## 旧样本怎么处理

先复制未保存的内容，再刷新旧管理页，核对源语、站内目标、批次、剩余项和原暂停状态。升级不会自动释放或重新提交样本。

- **受阻**时，只有确认放弃整批剩余工作才选 **Release blocked sample without AI**。全部未完成项退回 Failed，包含其中仍有效的行。保留历史、已完成项和现有译文。释放本身不启动 AI 或恢复普通队列。
- **有效且已暂停**的样本得到用量授权后可选择 **Resume Sample**。若配置变化、记录损坏或仍有在途请求，先停下核对。已发出的请求无法撤回。

![过期源语的样本受阻](evidence/sample-blocked.png)

![有效样本等待恢复](evidence/sample-ready.png)

## 显式请求和人工草稿

每次显式派发及回退前复核当前快照，写入时再核实全局清单代际。若遇到 `manual_interrupted`，应先核实提供商记录和译文结果，再判断是否需要重新请求。

候选与草稿分开显示。点击 **Use candidate in editor** 时，非空编辑框会要求确认。填入编辑框后，仍需单独保存。旧轮询、过期候选和自动刷新均不得替换未保存草稿。

![保留草稿并单独查看候选](evidence/review.png)

截图使用隔离 WordPress 组件及 Chrome 离线回放。后台处理函数、四语并发和跨版本升级分别验证。[四语结果](evidence/cross.txt) · [升级兼容](evidence/mixed.txt) · [两进程交错](evidence/processes-21.txt) · [后台处理](evidence/ajax-final.txt) · [浏览器操作](evidence/review-candidate.json)

## 验收边界

NAS 全套数据库 281 个必跑场景通过，最终安装包专项 10 组 356 条断言通过。未调用真实模型，未核实生产账单、持久对象缓存、多节点、峰值并发、外部缓存或历史生产队列。具体生产待验范围及当前提交的 GitHub CI 见两份 PR。
