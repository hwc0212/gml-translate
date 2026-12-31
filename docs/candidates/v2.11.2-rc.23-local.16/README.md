# GML Translate 2.11.2-rc.23-local.16

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.16.zip) · [验收报告及生产未验收项](REPORT.md) · [源码与测试](https://github.com/hwc0212/gml-translate/commit/44fa7ab408a1cd6e4e6d740e4c0f75cbe36f598a) · [文件校验清单](SHA256SUMS.txt)

NAS 隔离验收通过。CNXHE 现场触发原因仍未证实，生产尚未验收。仅供开发审阅和隔离测试。

安装包 SHA-256 为 `cdc2ad33367fc52010c2b31c5d0f2ad1198f0b762fe7a9044ac27cecd97c294b`。内置 Core 0.9.47。下载本目录后可运行 `sha256sum -c SHA256SUMS.txt` 校验文件，运行 `python3 evidence/verify.py` 复核已有的隔离记录。脚本不连接站点。
