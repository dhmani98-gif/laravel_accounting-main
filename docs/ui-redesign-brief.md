# SmartBooks UI redesign brief

## Mode

Redesign · Preserve. نحافظ على المسارات، أسماء حقول التسجيل، سلوك الإرسال، صفحات لوحة التحكم، ومركز الضرائب. نغيّر اللغة البصرية، توزيع المساحات، اتجاه الصفحة، والتصميم المتجاوب.

## Audit evidence

- الصفحة العامة: https://laravel-accounting-main.wasmer.app/
- الهبوط الحالي يخلط نصوصًا عربية مع عناصر إنجليزية مثل `Financial overview` و`Revenue` و`Tax-ready records`.
- `landing.blade.php` و`register.blade.php` يفرضان `lang="ar" dir="rtl"` ولا يقدمان مبدل لغة فعليًا.
- لوحة التحكم تستخدم `public/css/app.css` مع تدرجات بنفسجية قديمة وأنماط متكررة و`transition: all`.
- نصوص كثيرة ثابتة داخل القوالب، لذلك تغيير `App::setLocale()` لا يترجم التجربة كاملة.
- لقطة الهاتف/المتصفح تُظهر أن الهبوط يعمل، لكن الشريط العلوي وCTA والبطاقة التحليلية تحمل كثافة واتجاهًا مختلطًا.

## Preserve

- SmartBooks wordmark والرمز الحالي إلى حين توفير ملف شعار رسمي.
- المسارات `/`, `/register`, `/login`, `/dashboard`, `/tax-center`.
- أسماء حقول التسجيل وسلوك الدولة/المدينة/العملة وإعدادات الضريبة.
- معلومات الأسواق الأمريكية والألمانية والنماذج `1040`, `1120`, `UStVA`.

## Improve

- نظام ألوان موحد: كحلي عميق للنص والسطح الجانبي، أزرق SmartBooks للفعل الأساسي، أخضر محدود للحالات الناجحة، ودرجات حيادية واضحة.
- تخطيط RTL للعربية وLTR للإنجليزية والألمانية من `<html lang dir>` وليس من CSS ثابت.
- ترجمة حقيقية للهبوط والتسجيل ومركز الضرائب والتنقل، مع fallback عربي آمن.
- type scale ومسافات موحدة، أزرار بمقاس لمس 44px، focus واضح، وحالات hover/active/disabled.
- تقليل التدرجات والزخرفة، إزالة `transition: all`، ودعم `prefers-reduced-motion`.
- استبدال Bootstrap RTL الثابت بتحميل Bootstrap العادي/اتجاه ديناميكي أو CSS محلي لا يعكس عناصر LTR قسرًا.
- تحسين mobile first عند 375 و768 و1280 و1920 بكسل.

## Remove

- النصوص المختلطة داخل الصفحة نفسها عندما تكون لغة المستخدم English أو Deutsch.
- الألوان المتناثرة والتدرجات البنفسجية القديمة من الواجهة العامة.
- القيم التجريبية غير المترجمة مثل `Live`, `Revenue`, `Receivables`, `24 open`.

## Design read and dials

```yaml
artifact: SmartBooks marketing landing, registration, and accounting dashboard shell
 audience: US and European small-business owners and finance teams
 visual-language: calm financial workspace with editorial clarity and precise data surfaces
 mode: preserve
 visual-variance: 4/10
 motion-intensity: 2/10
 information-density: 6/10 in dashboard, 3/10 in landing
 asset-dependence: 2/10 because no official logo/image asset was supplied
 brand-fidelity: 8/10
```

## Design decisions

- Palette: `#0B1F33` ink, `#155EEF` primary, `#0F766E` success, `#F7F9FC` canvas, `#FFFFFF` surfaces, `#D9E2EC` borders, `#526173` muted text.
- Typography: Tajawal for Arabic and Latin fallback; use a single family consistently instead of mixing Inter and Tajawal inside the same page.
- Spacing: 4px base with 8px rhythm for components; page sections use 32/48/72px.
- Radius: 12px controls, 18px cards, 24px hero surfaces; no excessive pill shapes except tags.
- Shadows: one soft surface shadow and one elevated shadow; no stacked glow effects.
- Motion: 160ms press/focus feedback, 200ms hover transitions, ease-out curve; no movement when reduced motion is requested.

## Highest-risk change

الترجمة واتجاه الصفحة. يجب أن تبقى أسماء الحقول وقيم الدولة والعملة متوافقة مع الاختبارات الحالية، وأن ينتقل اتجاه الصفحة بالكامل عند تغيير اللغة دون قلب الأرقام أو الأكواد الضريبية.

## Verification plan

- Blade cache and PHP syntax.
- Existing Feature suite with temporary APP_KEY.
- Browser checks for `/`, `/register`, `/login`, and `/tax-center`.
- Viewports 375, 768, 1280, and 1920.
- Keyboard focus and visible labels.
- Language checks for Arabic RTL, English LTR, Deutsch LTR.
- Contrast check for body, buttons, muted text, borders, and focus ring.
- Public HTTP smoke test after GitHub/Wasmer deployment.
