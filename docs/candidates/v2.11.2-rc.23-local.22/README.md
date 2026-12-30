# GML Translate 2.11.2-rc.23-local.22

**开发候选，生产未验收。** [安装包](gml-translate-2.11.2-rc.23-local.22.zip) · [NAS 验收报告](REPORT.md) · [九张原始截图](screenshots) · [验收记录](evidence) · [文件校验](SHA256SUMS.txt)

[产品 PR #3](https://github.com/hwc0212/gml-translate/pull/3) 和 [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1) 共同实现独立的人工保护批次。安装包已经内含 Core 0.9.53。仅使用合成数据完成隔离验收，未操作生产。

![三个保护批次同时活动](screenshots/04-three-batches.png)

## 重点核对

- [四语缺项](screenshots/05-remaining.png) 与 [独立结束一批](screenshots/07-first-finished.png)。共享源文保留到最后一个覆盖批次安全结束。
- [并发记录](evidence/concurrency.txt) 和 [容量、写入故障与并发结束](evidence/boundaries.txt)。真实模型未调用。
- [各阶段状态](evidence/browser-state-summary.json) 和 [回退后独立复核](evidence/web-rechecked.json)。只有在安全结束新增批次并核实原保护恢复后才能回退到 local.21。
- [代码增量](https://github.com/hwc0212/gml-translate/compare/8df88d2396ff7802b3470b99fbaddc93b331f68c...4375c985e8147be120ebd7ed6851f0c41b478f0b) · [Core 增量](https://github.com/hwc0212/gml-translation-core/compare/240e983373a646196a8e91c80a5b2c38ea92bc7c...4af516d4e6fc954ecf621cf32d08fb31471ad0c0) · [验收与 Git 提交对应](evidence/commit-map.json)。

安装包 SHA-256 为 `cfce99677402ac41528fd04922279dc8ce83ea2f6f1b06a63b59133a08098f3a`。
