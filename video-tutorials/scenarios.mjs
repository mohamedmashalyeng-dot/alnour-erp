// Arabic (Egyptian, simple) narration scenarios. One per ERP page.
// Each segment: `say` is spoken AND shown as a caption; `do` drives the screen while it is spoken.
export const scenarios = [
  {
    id: '01-dashboard',
    title: 'لوحة التحكم',
    path: '',
    segments: [
      {
        say: 'دي لوحة التحكم. أول صفحة بتشوفها بعد تسجيل الدخول، وبتديك صورة سريعة عن شغل النهارده.',
      },
      {
        say: 'فوق على الشمال زر البيع الجديد. بيفتح لك شاشة البيع علطول من أي صفحة.',
        do: async (r, p) => { await r.focus(p.getByRole('link', { name: 'بيع جديد' }).first()); },
      },
      {
        say: 'هنا الاختصارات السريعة. من غير ما تدوّر في القايمة، تقدر تعمل بيع جديد، أو وصفة طبية، أو مرتجع، أو تضيف منتج، من نفس المكان.',
        do: async (r, p) => { await r.focus(p.getByText('اختصارات سريعة').locator('xpath=../..')); },
      },
      {
        say: 'وتحتها الأرقام المهمة: مبيعات النهارده، وعدد الفواتير، والمحصّل، والمبالغ المستحقة على العملاء.',
        do: async (r, p) => { await r.focus(p.getByText('مبيعات اليوم').locator('xpath=../../../..')); },
      },
      {
        say: 'وكمان المخزون: كام منتج نشط، وكام وحدة في المخزن، وتنبيهات المنتجات اللي قربت تخلص.',
        do: async (r, p) => { await r.focus(p.getByText('المنتجات النشطة').locator('xpath=../../../..')); },
      },
      {
        say: 'والقايمة على اليمين فيها كل أقسام النظام. اختار منها الصفحة اللي عايزها.',
        do: async (r, p) => { await r.focus(p.locator('aside, nav').first()); },
      },
    ],
  },
  {
    id: '02-products',
    title: 'المنتجات',
    path: 'products',
    segments: [
      {
        say: 'دي صفحة المنتجات. فيها كل النظارات والإطارات اللي في المحل، بالسعر والباركود والكمية.',
      },
      {
        say: 'مربع البحث فوق بتكتب فيه اسم المنتج، أو كوده، أو الباركود، أو الموديل، والنتيجة بتظهر على طول.',
        do: async (r, p) => { await r.focus(p.getByPlaceholder(/ابحث بالاسم/)); },
      },
      {
        say: 'وتقدر تضيّق النتايج بالتصنيف، أو العلامة التجارية، أو حالة المنتج.',
        do: async (r, p) => { await r.focus(p.getByPlaceholder(/ابحث بالاسم/).locator('xpath=../..')); },
      },
      {
        say: 'الجدول بيعرض اسم المنتج، والباركود، وسعر الشراء وسعر البيع، والكمية المتاحة، وهل المنتج نشط ولا لأ.',
        do: async (r, p) => { await r.focus(p.locator('table').first()); await r.scrollBy(180, 1500); },
      },
      {
        say: 'لو عايز تضيف منتج جديد، دوس على زر منتج جديد.',
        do: async (r, p) => { await r.scrollTop(); await r.focus(p.getByRole('link', { name: 'منتج جديد' })); },
      },
      {
        say: 'وزر طباعة الملصقات بيطبعلك ملصق الباركود للمنتجات اللي علّمت عليها، وزر التصدير بينزّل القايمة في ملف.',
        do: async (r, p) => { await r.focus(p.getByText('طباعة الملصقات').first()); },
      },
    ],
  },
];
