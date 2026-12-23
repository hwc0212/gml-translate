# GML Translate 2.11.2-rc.23-local.14

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.14.zip) · [安装包摘要](gml-translate-2.11.2-rc.23-local.14.zip.sha256) · [验收报告及生产未验收项](REPORT.md) · [校验清单](SHA256SUMS.txt)

安装包已内置 Core 0.9.46。这里记录的是合成测试站的结果，未合并或部署。复核数据请使用 [离线样本](evidence/offline-verification.zip)，该文件不用于 WordPress 安装。

## 缓存登记和恢复

登记失败时，已登记的资源数可以是 0。截图显示的是 UTC。报告使用北京时间。下方历史错误需结合事件时间判断。

![后台单独显示待登记、失败次数和下次可重试时间](evidence/screens/d-admin-registration.png)

一次正常到期回调重新登记 10 项，随后按 URL 验证并完成确认。详见 [执行记录](evidence/cron.json)。

![工作器完成验证，已登记待处理资源为零](evidence/screens/d-admin-verified.png)

## 两次原生附加 CSS 发布

测试色从棕色变为绿色。[浏览器计算样式](evidence/browser.json) 覆盖桌面英文、手机德语和西语。俄语由匿名 HTTP 采样覆盖。

| 窗口 | 首次发布 | 再次发布 |
| --- | --- | --- |
| 英文 1280 px | ![首次 英文 1280 px](evidence/screens/b-css-save1-1280.png) | ![再次 英文 1280 px](evidence/screens/b-css-save2-1280.png) |
| 德语 375 px | ![首次 德语 375 px](evidence/screens/b-css-save1-375.png) | ![再次 德语 375 px](evidence/screens/b-css-save2-375.png) |
| 西语 390 px | ![首次 西语 390 px](evidence/screens/b-css-save1-390.png) | ![再次 西语 390 px](evidence/screens/b-css-save2-390.png) |
