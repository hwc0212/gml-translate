# GML Translate 2.11.2-rc.23-local.17 · Core 0.9.48

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.17.zip) · [全面审查与验收报告](REPORT.md) · [离线验收证据及两份源码差异](gml-local17-review-evidence.zip) · [文件校验清单](SHA256SUMS.txt)

仅供开发审阅和隔离测试。安装文件为 `gml-translate-2.11.2-rc.23-local.17.zip`。证据 ZIP 用于离线核查，不可安装。生产未验收，未合并或部署。

## 核对方式

- 下载整个目录后运行 `sha256sum -c SHA256SUMS.txt`。单独下载插件时可用同名的 `.zip.sha256` 校验。
- 解压证据包后运行 `sha256sum -c CONTENTS.sha256`。包内含报告、两仓库差异和脱敏结果。站点名称及现场资源编号已隐去，测试结果保持原值。
- 原始隔离记录以验收时的本地提交号为准。[提交对应表](evidence/public-source.json)列出隐私邮箱调整后的公开版本。安装包与已验收的 ZIP 完全一致。

## 验收范围

[数据库完整回归](evidence/end.json) · [解包复测](evidence/zip-focus.json) · [四语升级对照](evidence/upgrade.json) · [故障与并发请求](evidence/matrix.json) · [匿名路由](evidence/real-routes.json) · [浏览器测试](evidence/browser.json)

生产 AJAX 事件原始原因、真实缓存链与历史队列出队情况、付费模型和第三方兼容性仍待验证。详见报告第 4 节。
