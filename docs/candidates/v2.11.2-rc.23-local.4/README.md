# GML Translate 2.11.2-rc.23-local.4 / Core 0.9.33

2026-12-11 复审候选。两类问题已修复；未合并、未部署。

- [安装包](gml-translate-2.11.2-rc.23-local.4.zip) · [SHA-256](gml-translate-2.11.2-rc.23-local.4.zip.sha256) · [报告及截图](REPORT.html) · [报告正文](REPORT.txt)
- [验收汇总](ACCEPTANCE_SUMMARY.json) · [最终ZIP安装及浏览器](INSTALLER_TEST_RESULTS.json) · [完整数据库回归](FULL_RESULT.json) · [静态检查](STATIC_RESULTS.json)
- [双编辑器浏览器](RECOVERY_BROWSER_RESULT.json) · [三语缺口浏览器](LIVE_GAP_BROWSER_RESULT.json)
- [Core最小运行时diff](CORE_MINIMAL.patch) · [后台最小diff](ADMIN_MINIMAL.patch) · [包内逐文件身份](PACKAGE.json)

P1：在既有provider lease下从数据库重查显式任务，正确交接普通/人工worker，并局部终结旧保护冲突请求。P2：失败表单保留转义、只读、无name的可复制草稿与原Context，仍须按最新快照重新确认。

182个数据库场景（含人工发布51场景/620断言）、32项浏览器检查、4条原生安装/升级路径、41个离线脚本与312个PHP语法检查均通过。全站AI开启；真实提供商调用为0。未测试真实计费、多节点缓存故障或生产主题/CDN；不保证所有并发时序或零缓存副作用。

仅FR已存而新原文已发布时，其他三语缺译继续阻止Finish；四语live/queued项齐全后正常解除，不自动补译、提优先级或补发已完成目标。未来源修改仍遵从正常AI规则。损坏保护不提供强制释放，具体边界见报告。

运行时 a8a2c06b6d7d0a0cee27e0a50586fdbf1ee466f2；Core 5a9001abf6774349dbbcab07a31ce98f74ffdff0；SHA-256 `596c5ea3b6ff7a55af4a89e91ce8a0a67378eed994faa1b20b850d67964ad9a8`。旧local.3原包/验收仍保留于相邻目录；本目录BASELINE_*为新增断言在原安装包上的预期失败/正常对照，不是新候选失败。FOCUSED_SUMMARY为早期源码overlay，最终验收以本目录安装与完整回归为准。
