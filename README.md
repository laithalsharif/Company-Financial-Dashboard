# لوحة أداء المبيعات · Sales Performance Dashboard

لوحة أداء عربية بتتحدث لحالها كل دقيقة لشركة توزيع مواد غذائية. بتقرأ مباشرة من داتابيس نظام المحاسبة (ERP) على SQL Server، وبتعرض المبيعات والتحصيل والأهداف والفئات والمصاريف والسيولة المتوقعة. وفيها **شاشة عرض** للتلفزيون بمكتب الإدارة.

> هاي نسخة عرض **ببيانات وهمية بالكامل**: الشركة والمندوبين والأرقام كلها مولّدة. النسخة الأصلية شغالة عند شركة حقيقية ومربوطة بنظامها.

**🔗 الديمو المباشر:** `https://lythalshryf396-prog.github.io/Company-Financial-Dashboard/#home`

![شاشة العرض](screenshots/tv-1.png)

## المشكلة اللي حلها

الإدارة كانت تعتمد على تقارير ورقية بتنطبع من نظام المحاسبة مرة باليوم. هاي اللوحة:
- بتقرأ من الداتابيس بحساب **قراءة فقط**، وبتحدث الأرقام كل دقيقة.
- **طابقت أرقامها مع التقارير الورقية** للمبيعات والربح والشيكات والمصاريف والتحصيل، والفرق كان بسيط جداً.
- بتحسب لكل مندوب ومجموعة وفئة: **المطلوب لتاريخه، والمطلوب يومياً، والمتوقع لآخر الشهر، ونسبة التحقيق**.
- بتعطي الإدارة صفحة تعدّل فيها الأهداف والإعدادات **بدون ما تلمس الكود**.

## المميزات

| | |
|---|---|
| **الملخص** | الكروت الأساسية، مسار المبيعات من الإجمالي للصافي ولكل مجموعة، المبيعات والتحصيل لآخر 12 شهر، المبيعات اليومية، الفئات وأعلى الأصناف |
| **أهداف المبيعات والتحصيل** | كل مندوب مقابل هدفه ومقابل الوقت اللي مرق من الشهر، مع تلوين: حقق / ماشي / متأخر |
| **الفئات** | دائرة توزيع المبيعات، وتحقيق الهدف السنوي، والربح لكل فئة |
| **المندوبين سنوي** | من أول السنة مقابل الهدف السنوي |
| **المصاريف** | كل بند مقابل موازنته السنوية، والمصاريف اليومية |
| **السيولة** | الرصيد المتوقع يوم بيوم من الشيكات الواردة والصادرة والمبيعات النقدية |
| **شاشة العرض** | شرائح بتتبدل لحالها للتلفزيون، مع جمل بتحكي شو صاير ومسابقة للمندوبين |
| **صفحة الإدارة** | أهداف المندوبين والفئات، الموازنات، إضافة وحذف ودمج مندوبين وفئات، توقيت التحديث، التجميد، والإعدادات العامة |

## الأدوات

**PHP · JavaScript · HTML/CSS · SQL Server (T-SQL) · SVG · JSON API**

- بدون أي framework أو مكتبة رسومات: كل الرسومات SVG مبنية من الصفر.
- الواجهة عربية من اليمين لليسار، وبتشتغل على الكمبيوتر والموبايل والتلفزيون.
- نسخ مؤقتة (cache) عشان ما ينضغط سيرفر الداتابيس، مع رجوع لآخر قراءة ناجحة إذا الداتابيس ما ردت.
- دخول بباسوردين: واحد للوحة، وواحد للإدارة.

## الملفات

| الملف | شو بيعمل |
|---|---|
| `index.php` | اللوحة نفسها: التبويبات والرسومات وشاشة العرض |
| `api.php` | بيرجع البيانات JSON للصفحة |
| `lib.php` | الاستعلامات والحسابات وتطبيق إعدادات الإدارة |
| `db.php` | الاتصال بـ SQL Server (pdo_dblib / pdo_sqlsrv) |
| `demo_data.php` | مولّد البيانات الوهمية لوضع الديمو |
| `targets.php` | صفحة الإدارة |
| `check.php` | فحص الاتصال بالداتابيس |
| `config.example.php` | مثال الإعدادات، بتنسخه باسم `config.php` |
| `docs/` | نسخة ثابتة للعرض على GitHub Pages |

## التشغيل محلياً

```bash
cp config.example.php config.php     # 'demo' => true
php -S localhost:8000
```

افتح `http://localhost:8000`: باسورد اللوحة `demo`، وباسورد الإدارة `admin`.

---

## English

A self-updating Arabic (RTL) sales dashboard for a food distribution company. It reads live from the company's ERP database on SQL Server through a read-only account, refreshes every minute, and includes a TV display mode for the management office.

> **This repository is a demo with fully synthetic data.** The company, salespeople and figures are generated. The original runs in production for a real company.

**Highlights**
- Built from the ground up with plain **PHP, JavaScript, HTML/CSS, T-SQL and SVG**: no frameworks, no chart libraries.
- Figures reconciled against the company's printed reports (sales, gross profit, cheques, expenses, collections).
- Per salesperson, group and category: target to date, required daily pace, month-end forecast and achievement.
- Cash-flow projection from incoming and outgoing post-dated cheques.
- TV mode with auto-rotating slides, generated headlines and a salespeople leaderboard.
- An admin page where managers change targets, budgets, merges and refresh schedules without touching code.
- File cache with stale-data fallback, so the ERP server isn't overloaded.

**Run locally:** `cp config.example.php config.php && php -S localhost:8000`, then log in with `demo` (dashboard) or `admin` (admin page).

## الصور · Screenshots

| | |
|---|---|
| ![الملخص](screenshots/home.png) | ![أهداف المبيعات](screenshots/sales.png) |
| ![الفئات](screenshots/cats.png) | ![السيولة](screenshots/cash.png) |
| ![مسابقة المندوبين](screenshots/tv-2.png) | ![صفحة الإدارة](screenshots/admin.png) |
