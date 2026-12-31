# GML Translate 2.11.2-rc.23-local.15 · Core 0.9.47

[WordPress 安装包](gml-translate-2.11.2-rc.23-local.15.zip) · [验收报告与回退](REPORT.md) · [SHA-256 清单](SHA256SUMS.txt) · [离线验收样本](evidence/offline-verification.zip)

安装包 SHA-256 为 `ae5fb36920e3aaf12a84716130601fc76317624267111ac5a97791b99a22a848`。仅供审阅与隔离测试。离线样本用于复算，不安装到 WordPress。

## 两次保存额外 CSS 后的前台

同一测试商品，首次发布后标题栏与左侧色条为棕色，再次发布后为绿色。每张截图的浏览器响应均为 HTTP 200，LiteSpeed 返回 HIT。主标题和说明保留。图中使用合成文案和语言前缀，俄语另有 HTTP 采样。

| 视口与语言 | 首次保存 | 再次保存 |
| --- | --- | --- |
| 英文桌面 1280 | ![英文第一次保存](evidence/screens/b-css-save1-1280.png) | ![英文第二次保存](evidence/screens/b-css-save2-1280.png) |
| 德语手机 375 | ![德语第一次保存](evidence/screens/b-css-save1-375.png) | ![德语第二次保存](evidence/screens/b-css-save2-375.png) |
| 西语手机 390 | ![西语第一次保存](evidence/screens/b-css-save1-390.png) | ![西语第二次保存](evidence/screens/b-css-save2-390.png) |

## 登记失败到自动恢复

首图中 Resources pending 为 0，另有一条待登记记录，失败 1 次。该记录尚未转换为资源任务。时间为 UTC。

![登记失败后等待现有事件](evidence/screens/d-admin-registration.png)

既有到期事件重新登记 10 项，随后全部通过验证。历史错误仍可查阅。详见 [定时事件记录](evidence/state/d/fault-cron.json)。

![确认后待处理为零](evidence/screens/d-admin-verified.png)
