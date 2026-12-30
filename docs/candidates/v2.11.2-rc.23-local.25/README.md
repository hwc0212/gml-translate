# GML Translate 2.11.2-rc.23-local.25 · Core 0.9.56

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.25.zip) · [隔离验收报告](REPORT.md) · [含离线图文报告与测试夹具的证据 ZIP](GML-local25-evidence.zip) · [16 张原始截图](screenshots) · [校验清单](SHA256SUMS.txt)

仅供开发审阅。插件已内置 Core。WordPress 只使用上面的安装包。证据包供离线查看，不可安装。安装包 SHA-256 为 `3b963dc959a2922ea3e6abffd390bb64910ebae44ba955355c2cb6543e3a7753`。

## 人工译文与多批次

两个新批次与旧批次并存。保存一条法语人工译文后，A 的缺项从 8 降至 7，B 仍为 8。补齐共享译文并结束 A 后，B 仍持有共享项，另有 4 条独立缺项。不同批次的缺项可能重叠。

![三个独立保护批次](screenshots/04-three-batches.png)

[法语保存后](screenshots/06-manual-fr.png) · [结束 A 后](screenshots/07-first-finished.png) · [安全回退](screenshots/09-rollback.png) · [四进程并发](evidence/concurrency.txt) · [四语跨进程读回](evidence/late.log)

## WooCommerce 图库

同一批合成图注，初包 8 个位置显示了多余的实体编码。最终包 20/20 处与预期一致。译文语义和产品参数仍需人工核对。

| 本轮初包，已淘汰 | 最终安装包 |
| --- | --- |
| ![初包俄语图注](screenshots/initial-ru-2.png) | ![最终俄语图注](screenshots/gallery-ru-2.png) |

## 离线复核

在此目录执行 `sha256sum -c SHA256SUMS.txt` 和 `python3 verify.py`，或解压证据 ZIP 后运行 `python3 verify.py /path/to/gml-translate-2.11.2-rc.23-local.25.zip`。复核不访问网络或运行站点。仓库可读副本去除了日志末尾多余的空行。证据 ZIP 保留原始文件和 NAS 验收时的本地 Core 提交号，GitHub 对应关系见 [source-map.json](source-map.json)。[检查摘要](CHECKS.txt)及[数据库结果](evidence/db.json)可独立查看。

未接触生产，未合并或上线。生产站历史译文、实际缓存与队列、第三方主题、真实服务商和生产回退均未验收。
