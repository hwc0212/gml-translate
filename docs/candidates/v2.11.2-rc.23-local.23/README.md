# GML Translate 2.11.2-rc.23-local.23 · Core 0.9.54

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.23.zip) · [NAS 验收报告](REPORT.md) · [15 张截图](screenshots) · [脱敏证据](evidence) · [文件校验值](SHA256SUMS.txt)

**开发候选，尚未生产验收。** 复核 [产品 PR #3](https://github.com/hwc0212/gml-translate/pull/3) 与 [Core PR #1](https://github.com/hwc0212/gml-translation-core/pull/1)。安装包已包含锁定的 Core。SHA-256 为 `1d3d4f66d0d67d9a7f487fb6043d8d2bc9d8aeab0e24fc8e31ff65d169f16ad4`。

![关联卡片与编码空格的合成样本对照](screenshots/10-comparison.png)

- [代码增量](https://github.com/hwc0212/gml-translate/compare/4091ca1077494ab761ad82190ea06b64357c27e0...bc14cb6c44cf158a041089a3f5716ee8c3a6e49e) 和 [Core 增量](https://github.com/hwc0212/gml-translation-core/compare/4af516d4e6fc954ecf621cf32d08fb31471ad0c0...d77d3416491414a70b292e87e8b314573cccf487) 对应[源码与安装包核验](evidence/commit-map.json)。上图是浏览器渲染两个安装包的合成样本，其他截图取自隔离测试站。
- [迁移场景](evidence/migrate.json) 包括六种语言的模拟响应、真实数据库确认与失败保护。[首轮夹具纠正](evidence/fixture-correction.txt) 单独保留。初次标签 rollback 代表 local.21 起始版本，实际回退见 [三个活动批次时回退](screenshots/back-active.png) 和 [最终回退](screenshots/final-rollback.png)。
- [人工保护](screenshots/04-three-batches.png) 在四语并发及两个商品分批结束后保留原范围。[并发记录](evidence/concurrency.txt) 和 [回退状态](evidence/web-final-rollback.json) 可供核对。
- 在此目录执行 `sha256sum -c SHA256SUMS.txt` 和 `python3 verify.py` 可离线核对已有记录。脚本不联网，不运行 WordPress。产品集成记录的三列依次是退出码、PASS 标记数、PHP Warning 次数，有些脚本只输出 OK。测试记录已移除环境路径。
- 真实主题、LiteSpeed/CDN、迁移最终确认和剩余队列均待另行验收。没有调整线上 AI、译文、重试或索引门槛。
