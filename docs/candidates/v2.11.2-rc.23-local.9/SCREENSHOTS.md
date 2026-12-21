# local.9 隔离效果截图

2026-12-21，最终安装包、真实 OLS/LiteSpeed 合成测试站。不是生产截图。22 项浏览器断言通过、JS 异常 0。

## 原生插件列表：local.9 与 LiteSpeed 7.9.4

![原生插件列表：local.9 与 LiteSpeed 7.9.4](screens/installed-local9.png)

## 源/目标完成后 pending=0；历史 old_render_version 错误仍保留

![源/目标完成后 pending=0；历史 old_render_version 错误仍保留](screens/cache-completed.png)

## 原有人工保护仍 Active，全站 AI 未关闭

![原有人工保护仍 Active，全站 AI 未关闭](screens/protection-retained.png)

## 德语源地址跳至目标页，更新后的人工译文仍可见

![德语源地址跳至目标页，更新后的人工译文仍可见](screens/german-manual-target.png)

## 法语源地址跳至正确目标页

![法语源地址跳至正确目标页](screens/french-redirect-target.png)

缓存页面末次 scope 可能是 XML；历史错误不会因完成而删除。截图不证明所有 CDN 节点已刷新，也不代表 A081 保存问题已修复。
