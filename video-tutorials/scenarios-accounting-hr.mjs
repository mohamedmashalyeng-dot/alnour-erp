// Accounting, expenses, HR and payroll. Narration: simple Egyptian Arabic.
const T = (p, t, o) => p.getByText(t, o);
const BTN = (p, n, o) => p.getByRole('button', { name: n, ...o });
const LNK = (p, n, o) => p.getByRole('link', { name: n, ...o });
const TBL = (p) => p.locator('table').first();
const HEAD = (p) => p.getByRole('heading').first();
const card = (p, t) => p.getByText(t, { exact: false }).first().locator('xpath=ancestor::*[contains(@class,"card")][1]');
const search = (p, re) => p.getByPlaceholder(re);
const filtersOf = (p, re) => p.getByPlaceholder(re).locator('xpath=../..');
const dates = (p) => p.locator('input[type=date]');
const REPORTS = (p) => LNK(p, 'قائمة الدخل').first().locator('xpath=..');
const K = 'قسم المحاسبة';
const E = 'قسم المصروفات';
const H = 'قسم الموارد البشرية';

export const scenarios = [
  // ───────────────────────── Accounting ─────────────────────────
  {
    id: '30-financial-dashboard', title: 'اللوحة المالية', path: 'accounting', kicker: K,
    segments: [
      { say: 'دي اللوحة المالية. بتوريك وضع فلوس المحل في نظرة واحدة.' },
      { say: 'فوق بتحدد الفترة اللي عايز تشوفها، من تاريخ إلى تاريخ.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1)]); } },
      { say: 'وفيه أرصدة الصناديق، وفلوس العملاء اللي لسه عليهم، وفلوس الموردين اللي لسه عليك.',
        do: async (r, p) => { await r.focusAll([LNK(p, /أرصدة الصناديق/), LNK(p, /ذمم العملاء/), LNK(p, /ذمم الموردين/)]); } },
      { say: 'والجدول بيوريك لكل فرع: الإيرادات، وتكلفة البضاعة، ومجمل الربح، والمصروفات، وصافي الربح.',
        do: async (r, p) => { await r.focus(TBL(p)); } },
    ],
  },
  {
    id: '31-chart-of-accounts', title: 'دليل الحسابات', path: 'accounting/accounts', kicker: K,
    segments: [
      { say: 'دي صفحة دليل الحسابات. هي قايمة كل الحسابات اللي النظام بيسجل فيها فلوس المحل، زي الصندوق والبنك والمبيعات والإيجار.' },
      { say: 'الحسابات متقسمة لمجموعات: الأصول، والالتزامات، وحقوق الملكية، والإيرادات، والمصروفات.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'تقدر تضيف حساب جديد، أو تعدّل حساب موجود.', do: async (r, p) => { await r.focus(BTN(p, 'حساب جديد')); } },
      { say: 'وزر قواعد الترحيل بيحدد أي حساب يتسجل فيه كل نوع عملية، زي المبيعات والمشتريات. غالبًا مش هتحتاج تغيّره.',
        do: async (r, p) => { await r.focus(p.getByText('قواعد الترحيل').first()); } },
    ],
  },
  {
    id: '32-journal', title: 'القيود اليومية', path: 'accounting/journal', kicker: K,
    segments: [
      { say: 'دي صفحة القيود اليومية. كل عملية مالية في النظام بتسجّل هنا كقيد.' },
      { say: 'معظم القيود بتتعمل لوحدها، لما تبيع أو تشتري أو تدفع مصروف. عمود المصدر بيوريك القيد جه منين.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'ابحث بالرقم أو الوصف، وحدد فترة بالتاريخ.', do: async (r, p) => { await r.focus(filtersOf(p, /الرقم أو الوصف/)); } },
      { say: 'ولو محتاج تسجّل عملية مالية بإيدك، دوس قيد يدوي.', do: async (r, p) => { await r.focus(LNK(p, 'قيد يدوي')); } },
    ],
  },
  {
    id: '33-journal-create', title: 'قيد يدوي', path: 'accounting/journal/create', kicker: K,
    segments: [
      { say: 'دي صفحة إنشاء قيد يدوي. بتستخدمها للعمليات اللي النظام مبيسجلهاش لوحده.' },
      { say: 'اكتب التاريخ والوصف، وبعدين سطور القيد: اختار الحساب، وحط المبلغ في خانة مدين أو دائن.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'القاعدة الأساسية إن إجمالي المدين لازم يساوي إجمالي الدائن، وإلا النظام مش هيقبل القيد.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'تقدر تضيف سطور بزر إضافة سطر، وبعدين تحفظه كمسودة وتراجعه قبل ما تعتمده.', do: async (r, p) => { await r.focusAll([BTN(p, 'إضافة سطر'), BTN(p, 'حفظ كمسودة')]); } },
    ],
  },
  {
    id: '34-journal-details', title: 'تفاصيل القيد', path: 'accounting/journal/1', kicker: K,
    segments: [
      { say: 'دي تفاصيل قيد واحد.' },
      { say: 'الجدول بيوريك كل سطر: الحساب، والفرع، والوصف، والمبلغ المدين والمبلغ الدائن.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'القيد اللي اتسجل مبيتعدّلش. لو فيه غلطة، دوس عكس القيد، والنظام بيعمل قيد عكسي يلغي أثره.', do: async (r, p) => { await r.focus(BTN(p, 'عكس القيد')); } },
      { say: 'وتقدر تطبع القيد من زر طباعة.', do: async (r, p) => { await r.focus(BTN(p, 'طباعة')); } },
    ],
  },
  {
    id: '35-periods', title: 'الفترات المحاسبية', path: 'accounting/periods', kicker: K,
    segments: [
      { say: 'دي صفحة الفترات المحاسبية. كل شهر فترة، وتقدر تقفلها لما تخلّص حساباتها.' },
      { say: 'الجدول بيوريك كل فترة، وعدد القيود اللي فيها، وحالتها: مفتوحة أو مقفولة.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'لما تدوس إقفال الفترة، مفيش حد يقدر يسجّل أو يعدّل أي عملية في الشهر ده. وده بيحمي أرقامك بعد ما تراجعها.', do: async (r, p) => { await r.focus(BTN(p, 'إقفال الفترة').first()); } },
      { say: 'ولو احتجت تصحح حاجة، زر إعادة فتح بيرجّع الفترة مفتوحة.', do: async (r, p) => { await r.focus(BTN(p, 'إعادة فتح').first()); } },
    ],
  },
  {
    id: '36-trial-balance', title: 'ميزان المراجعة', path: 'accounting/reports/trial-balance', kicker: K,
    segments: [
      { say: 'دي صفحة ميزان المراجعة. بتوريك رصيد كل حساب في تاريخ معين.' },
      { say: 'اختار التاريخ من فوق، والجدول بيعرض الحسابات بأرصدتها المدينة والدائنة.', do: async (r, p) => { await r.focus(dates(p).first()); await r.focus(TBL(p)); } },
      { say: 'ولازم إجمالي المدين يساوي إجمالي الدائن. لو ساووا بعض، يبقى حساباتك سليمة.', do: async (r, p) => { await r.scrollBy(2000, 1500); await r.focus(TBL(p).locator('tfoot, tr').last()); } },
      { say: 'ومن الأزرار اللي فوق تقدر تنتقل لباقي التقارير المالية.', do: async (r, p) => { await r.scrollTop(); await r.focus(REPORTS(p)); } },
    ],
  },
  {
    id: '37-general-ledger', title: 'دفتر الأستاذ العام', path: 'accounting/reports/ledger', kicker: K,
    segments: [
      { say: 'دي صفحة دفتر الأستاذ. بتوريك كل حركة حصلت على حساب معين، بالتفصيل.' },
      { say: 'اختار الحساب، وحدد الفترة بالتاريخ.', do: async (r, p) => { await r.focusAll([p.locator('main select').first(), dates(p).first(), dates(p).nth(1)]); } },
      { say: 'هتشوف كل حركة، وبعدها الرصيد. وده بيفيدك لما تدوّر على سبب رقم في حساب معين.', do: async (r, p) => { await r.focus(HEAD(p).locator('xpath=ancestor::main//div[contains(@class,"card")][1]')); } },
    ],
  },
  {
    id: '38-income-statement', title: 'قائمة الدخل', path: 'accounting/reports/income-statement', kicker: K,
    segments: [
      { say: 'دي قائمة الدخل. بتجاوبك على سؤال: المحل كسب ولا خسر في الفترة دي؟' },
      { say: 'اختار الفترة بالتاريخ.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1)]); } },
      { say: 'القايمة بتبدأ بالإيرادات، وتخصم تكلفة البضاعة فيطلع مجمل الربح، وبعدين تخصم المصروفات فيطلع صافي الربح.', do: async (r, p) => { await r.focus(HEAD(p).locator('xpath=ancestor::main//div[contains(@class,"card")][1]')); } },
      { say: 'ومن الأزرار تقدر تقارن الفترة بالشهور اللي فاتت، أو بنفس الفترة في السنين اللي فاتت.', do: async (r, p) => { await r.focusAll([T(p, 'مقارنة شهرية'), T(p, 'مقارنة سنوية')]); await r.click(T(p, 'مقارنة شهرية')); } },
    ],
  },
  {
    id: '39-balance-sheet', title: 'الميزانية العمومية', path: 'accounting/reports/balance-sheet', kicker: K,
    segments: [
      { say: 'دي الميزانية العمومية. بتوريك المحل بيملك إيه وعليه إيه في يوم معين.' },
      { say: 'اختار التاريخ اللي عايز تشوفه.', do: async (r, p) => { await r.focus(dates(p).first()); } },
      { say: 'الأصول هي اللي يملكها المحل، زي النقدية والمخزون وفلوس العملاء. والالتزامات هي اللي عليه، زي فلوس الموردين.', do: async (r, p) => { await r.focus(HEAD(p).locator('xpath=ancestor::main//div[contains(@class,"card")][1]')); } },
      { say: 'والباقي بعد كده حقوق الملكية. ولازم إجمالي الأصول يساوي الالتزامات زائد حقوق الملكية.', do: async (r, p) => { await r.scrollBy(500, 1500); } },
    ],
  },
  {
    id: '40-cash-flow', title: 'قائمة التدفقات النقدية', path: 'accounting/reports/cash-flow', kicker: K,
    segments: [
      { say: 'دي قائمة التدفقات النقدية. بتوريك الفلوس دخلت منين وخرجت فين في الفترة.' },
      { say: 'حدد الفترة من فوق.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1)]); } },
      { say: 'بتشوف الفلوس اللي دخلت من المبيعات، والفلوس اللي خرجت في المصروفات والمشتريات والرواتب، والرصيد في الآخر.', do: async (r, p) => { await r.focus(HEAD(p).locator('xpath=ancestor::main//div[contains(@class,"card")][1]')); } },
    ],
  },
  {
    id: '41-vat-report', title: 'تقرير ضريبة القيمة المضافة', path: 'accounting/reports/vat', kicker: K,
    segments: [
      { say: 'دي صفحة تقرير ضريبة القيمة المضافة.' },
      { say: 'حدد الفترة، والجدول بيعرض كل فاتورة بإجماليها، والضريبة اللي عليها، وأي مرتجع.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1)]); await r.focus(TBL(p)); } },
      { say: 'وتقدر تطبع التقرير أو تصدّره لملف، وتديه للمحاسب.', do: async (r, p) => { await r.focusAll([BTN(p, 'تصدير').first(), BTN(p, /طباعة/)]); } },
    ],
  },
  {
    id: '42-aging-report', title: 'أعمار الديون', path: 'accounting/reports/aging', kicker: K,
    segments: [
      { say: 'دي صفحة أعمار الديون. بتوريك مين مدين للمحل ومن امتى.' },
      { say: 'فيه تبويبين: ذمم العملاء، وهي فلوس العملاء اللي عليهم، وذمم الموردين، وهي فلوسهم اللي عليك.', do: async (r, p) => { await r.focusAll([BTN(p, 'ذمم العملاء'), BTN(p, 'ذمم الموردين')]); } },
      { say: 'الجدول بيعرض كل فاتورة لسه عليها فلوس، والعميل، وعمرها بالأيام، والمبلغ المتبقي.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'كل ما العمر زاد، يبقى لازم تتواصل مع العميل وتحصّل فلوسك.', do: async (r, p) => { await r.focus(T(p, 'العمر (يوم)')); } },
    ],
  },
  {
    id: '43-revenue-report', title: 'تقرير الإيرادات', path: 'accounting/reports/revenue', kicker: K,
    segments: [
      { say: 'دي صفحة تقرير الإيرادات. بتوريك المحل بيكسب كام.' },
      { say: 'اختار العرض: يومي، أو شهري، أو سنوي، وحدد الفترة.', do: async (r, p) => { await r.focusAll([BTN(p, 'يومي'), BTN(p, 'سنوي')]); await r.click(BTN(p, 'شهري')); } },
      { say: 'الجدول بيعرض لكل فترة إيرادات المبيعات، والإيرادات الأخرى، والإجمالي.', do: async (r, p) => { await r.focus(TBL(p)); } },
    ],
  },
  {
    id: '44-cash', title: 'إدارة النقدية', path: 'cash', kicker: K,
    segments: [
      { say: 'دي صفحة إدارة النقدية. بتتابع فيها الفلوس اللي في درج الكاشير.' },
      { say: 'الجدول فوق بيوريك كل صندوق في كل فرع، ورصيده الدفتري. وتقدر تفتح وردية جديدة من نفس المكان.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'لما الوردية تخلص، دوس جرد وإغلاق الوردية. بتعدّ الفلوس، والنظام يقارنها باللي المفروض يكون، ويوريك الفرق.', do: async (r, p) => { await r.focus(BTN(p, 'جرد وإغلاق الوردية')); } },
      { say: 'وزر إيداع وسحب وتحويل بتنقل بيه فلوس بين الصندوق والبنك، زي لما تودّع إيراد اليوم.', do: async (r, p) => { await r.focus(BTN(p, 'إيداع / سحب / تحويل')); } },
      { say: 'وتقدر تضيف صندوق جديد، وكمان تشوف سجل الورديات والحركات اللي فاتت تحت.', do: async (r, p) => { await r.focus(BTN(p, 'إضافة صندوق')); await r.scrollBy(400, 1200); } },
    ],
  },
  {
    id: '45-bank', title: 'الحسابات البنكية', path: 'bank', kicker: K,
    segments: [
      { say: 'دي صفحة الحسابات البنكية.' },
      { say: 'الجدول بيعرض كل حساب بنكي، واسم البنك، ورقم الحساب، والرصيد الدفتري، والرصيد اللي اتسوّى مع كشف البنك.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'دوس حساب بنكي جديد عشان تضيف حساب. وإيداع وسحب وتحويل بتحرّك فلوس من وإلى البنك.', do: async (r, p) => { await r.focus(BTN(p, 'حساب بنكي جديد')); } },
      { say: 'وزر الحركات بيوريك كل اللي دخل وخرج من الحساب. وزر تسوية بيفتح صفحة مطابقة كشف البنك.', do: async (r, p) => { await r.focus(LNK(p, 'تسوية').first()); } },
    ],
  },
  {
    id: '46-bank-reconcile', title: 'تسوية الحساب البنكي', path: 'bank/1/reconcile', kicker: K,
    segments: [
      { say: 'دي صفحة تسوية الحساب البنكي. بتتأكد فيها إن أرقام النظام زي كشف حساب البنك بالظبط.' },
      { say: 'اكتب تاريخ الكشف، ورصيده اللي في الورقة اللي جاية من البنك.', do: async (r, p) => { await r.focus(dates(p).first().locator('xpath=ancestor::*[contains(@class,"card")][1]')); } },
      { say: 'بعدين علّم على كل حركة ظاهرة في كشف البنك، من الإيداعات والسحوبات اللي في الجدول.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'ولما تظبط الأرقام، دوس حفظ التسوية.', do: async (r, p) => { await r.focus(BTN(p, 'حفظ التسوية')); } },
    ],
  },

  // ───────────────────────── Expenses ─────────────────────────
  {
    id: '47-expenses', title: 'المصروفات', path: 'expenses', kicker: E,
    segments: [
      { say: 'دي صفحة المصروفات. بتسجّل فيها كل فلوس المحل بيصرفها، زي الإيجار والكهرباء والإعلانات.' },
      { say: 'الجدول فيه رقم المصروف، وتاريخه، والتصنيف، والوصف، والمبلغ، وحالته.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'المصروف بيعدّي بمراحل: بيتسجل كمسودة، وبعدين بيتبعت للاعتماد، ولما حد يوافق عليه بيتسجل في الحسابات. اللي سجّله مش بيقدر يوافق عليه بنفسه.', do: async (r, p) => { await r.focus(T(p, /بانتظار الاعتماد/)); } },
      { say: 'وتقدر تحدد فترة بالتاريخ، وتصدّر أو تطبع القايمة.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1)]); } },
      { say: 'ودوس مصروف جديد عشان تسجّل مصروف. ومصروفات الفروع بتوريك المصروفات مقسّمة على الفروع.', do: async (r, p) => { await r.focus(LNK(p, 'مصروف جديد')); } },
    ],
  },
  {
    id: '48-expense-create', title: 'مصروف جديد', path: 'expenses/create', kicker: E,
    segments: [
      { say: 'دي صفحة تسجيل مصروف جديد.' },
      { say: 'اكتب التاريخ، واختار التصنيف، واكتب وصف بسيط للمصروف.', do: async (r, p) => { await r.focus(dates(p).first().locator('xpath=ancestor::*[contains(@class,"card")][1]')); } },
      { say: 'حط المبلغ، واختار الفلوس طلعت منين: من الصندوق، أو من البنك، أو بإنستاباي.', do: async (r, p) => { await r.focus(p.getByPlaceholder('0.00').locator('xpath=../..')); } },
      { say: 'وتقدر ترفع صورة الفاتورة أو الإيصال.', do: async (r, p) => { await r.focus(p.locator('input[type=file]').locator('xpath=../..')); } },
      { say: 'وبعدين احفظه كمسودة، أو احفظه وابعته للاعتماد على طول.', do: async (r, p) => { await r.focusAll([BTN(p, 'حفظ كمسودة'), BTN(p, 'حفظ وإرسال للاعتماد')]); } },
    ],
  },
  {
    id: '49-branch-expenses', title: 'مصروفات الفروع', path: 'expenses/branches', kicker: E,
    segments: [
      { say: 'دي صفحة مصروفات الفروع. بتقارن فيها مصروفات كل فرع.' },
      { say: 'فوق ملخص بالتصنيفات: كام صُرف على الإيجار، وكام على الكهرباء، وكام على الرواتب.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'وتحته قايمة بكل مصروف، والفرع اللي صرفه، ومنين اتدفع. وتقدر تفلتر بالتاريخ.', do: async (r, p) => { await r.scrollBy(400, 1200); await r.focus(p.locator('table').last()); } },
    ],
  },
  {
    id: '50-expense-details', title: 'تفاصيل المصروف', path: 'expenses/1', kicker: E,
    segments: [
      { say: 'دي تفاصيل مصروف واحد.' },
      { say: 'بتشوف بياناته كلها: التصنيف، والمبلغ، وطريقة الدفع، وحالته، ومين سجّله ومين وافق عليه.', do: async (r, p) => { await r.focus(HEAD(p).locator('xpath=ancestor::main//div[contains(@class,"card")][1]')); } },
      { say: 'وقسم الإيصالات فيه الصور اللي اترفعت.', do: async (r, p) => { await r.focus(T(p, 'الإيصالات / الفواتير').locator('xpath=ancestor::*[contains(@class,"card")][1]')); } },
      { say: 'ورابط القيد اللي فوق بيفتح القيد المحاسبي اللي اتسجل للمصروف ده.', do: async (r, p) => { await r.focus(LNK(p, /JE-/)); } },
    ],
  },

  // ───────────────────────── HR ─────────────────────────
  {
    id: '51-employees', title: 'الموظفون', path: 'hr/employees', kicker: H,
    segments: [
      { say: 'دي صفحة الموظفين. فيها كل العاملين في المحل وبياناتهم الأساسية.' },
      { say: 'ابحث بالاسم أو الرمز أو الهاتف أو القسم.', do: async (r, p) => { await r.focus(search(p, /ابحث بالاسم/)); } },
      { say: 'الجدول فيه الاسم، والمسمى الوظيفي، والفرع، والجوال، وتاريخ التعيين، وهل الموظف على رأس العمل.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'دوس على اسم الموظف عشان تفتح ملفه. وزر موظف جديد بيضيف موظف. وفوق روابط سريعة للحضور والانصراف وطلبات الإجازة.', do: async (r, p) => { await r.focusAll([LNK(p, 'موظف جديد'), LNK(p, 'الحضور والانصراف'), LNK(p, 'طلبات الإجازة')]); } },
    ],
  },
  {
    id: '52-employee-profile', title: 'ملف الموظف', path: 'hr/employees/2', kicker: H,
    segments: [
      { say: 'دي صفحة ملف موظف واحد. كل حاجة عنه في مكان واحد، في تبويبات.' },
      { say: 'تبويب الملف فيه بياناته: الاسم والمسمى الوظيفي والاتصال وتاريخ التعيين، وتقدر تعدّلها وتدوس حفظ.', do: async (r, p) => { await r.focus(BTN(p, 'الملف').locator('xpath=..')); } },
      { say: 'تبويب الحضور والانصراف بيوريك حضوره وتأخيره وغيابه.', do: async (r, p) => { await r.click(BTN(p, 'الحضور والانصراف')); await r.focus(BTN(p, 'الحضور والانصراف')); } },
      { say: 'والإجازات بتوريك إجازاته ورصيده. وسجل الرواتب بيوريك الراتب والعلاوات اللي اتغيّرت.', do: async (r, p) => { await r.click(BTN(p, 'الإجازات')); await r.click(BTN(p, 'سجل الرواتب')); } },
      { say: 'وتقييمات الأداء بتسجّل فيها تقييم الموظف بتقدير من واحد لخمسة، ونقاط القوة وإيه اللي يتحسّن.', do: async (r, p) => { await r.click(BTN(p, 'تقييمات الأداء')); } },
    ],
  },
  {
    id: '53-attendance', title: 'الحضور والانصراف', path: 'hr/attendance', kicker: H,
    segments: [
      { say: 'دي صفحة الحضور والانصراف. بتسجّل فيها حضور الموظفين كل يوم.' },
      { say: 'اختار اليوم من فوق.', do: async (r, p) => { await r.focus(dates(p).first()); } },
      { say: 'لكل موظف اختار حالته: حاضر، أو متأخر، أو غايب، أو نص يوم، أو إجازة رسمية، واكتب وقت الحضور والانصراف.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'وزر تسجيل الباقين كحاضرين بيوفّر وقتك، بيسجّل كل اللي لسه ما اتسجلوش كحاضرين مرة واحدة.', do: async (r, p) => { await r.focus(BTN(p, 'تسجيل الباقين كحاضرين')); } },
      { say: 'التأخير والغياب بيتحسبوا في مسير الرواتب بعد كده.', do: async (r, p) => { await r.focus(HEAD(p)); } },
    ],
  },
  {
    id: '54-leave', title: 'طلبات الإجازة', path: 'hr/leave', kicker: H,
    segments: [
      { say: 'دي صفحة طلبات الإجازة.' },
      { say: 'التبويبات بتقسّم الطلبات: معلّق، وموافق عليه، ومرفوض، وملغى.', do: async (r, p) => { await r.focusAll([T(p, 'معلق', { exact: true }), T(p, 'الكل', { exact: true })]); } },
      { say: 'الجدول فيه الموظف، ونوع الإجازة، والفترة، وعدد الأيام، والسبب.', do: async (r, p) => { await r.click(T(p, 'الكل', { exact: true })); await r.focus(TBL(p)); } },
      { say: 'لو الطلب معلّق، دوس اعتماد أو رفض، واكتب ملاحظة لو حبيت.', do: async (r, p) => { await r.click(T(p, 'معلق', { exact: true })); await r.focusAll([BTN(p, 'اعتماد').first(), BTN(p, 'رفض').first()]); } },
      { say: 'وزر إضافة طلب إجازة بتسجّل بيه إجازة لموظف.', do: async (r, p) => { await r.focus(BTN(p, 'إضافة طلب إجازة')); } },
    ],
  },
  {
    id: '55-performance', title: 'أداء الموظفين', path: 'hr/performance', kicker: H,
    segments: [
      { say: 'دي صفحة أداء الموظفين. تقرير بيقارن بين الموظفين في فترة تحددها.' },
      { say: 'حدد الفترة بالتاريخ.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1)]); } },
      { say: 'لكل موظف بتشوف عدد مبيعاته وقيمتها ومتوسط الفاتورة، وكمان أيام الحضور والتأخير والغياب وساعات العمل.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'وآخر عمود فيه آخر تقييم اتسجّل له.', do: async (r, p) => { await r.focus(T(p, 'آخر تقييم')); } },
    ],
  },
  {
    id: '56-my-hr', title: 'حضوري وإجازاتي', path: 'hr/me', kicker: H,
    segments: [
      { say: 'دي صفحة حضوري وإجازاتي. الموظف بيستخدمها لنفسه.' },
      { say: 'لما توصل الشغل دوس تسجيل الحضور، ولما تمشي دوس تسجيل الانصراف.', do: async (r, p) => { await r.focus(BTN(p, 'تسجيل الحضور')); } },
      { say: 'وتقدر تطلب إجازة: اختار التاريخ من وإلى، واكتب السبب، ودوس طلب إجازة.', do: async (r, p) => { await r.focusAll([dates(p).first(), dates(p).nth(1), BTN(p, 'طلب إجازة')]); } },
      { say: 'وتحت بتشوف طلباتك وحالتها، وسجل حضورك.', do: async (r, p) => { await r.focus(TBL(p)); } },
    ],
  },
  {
    id: '57-payroll', title: 'الرواتب', path: 'payroll', kicker: H,
    segments: [
      { say: 'دي صفحة الرواتب. بتحسب فيها مرتبات الموظفين كل شهر.' },
      { say: 'كل صف مسير رواتب لشهر، فيه عدد الموظفين، والإجمالي، وصافي الراتب، وحالته.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'عشان تعمل مسير شهر جديد، اختار الشهر ودوس إعداد مسير الرواتب. النظام بيحسب لكل موظف راتبه، ويخصم التأخير والغياب.', do: async (r, p) => { await r.focusAll([p.locator('input[type=month]'), BTN(p, 'إعداد مسير الرواتب')]); } },
      { say: 'بعدها بتراجع المسير وتعتمده، وبعدين تسجّل الدفع. ودوس الموظفون والرواتب عشان تدير بيانات الموظفين.', do: async (r, p) => { await r.focus(LNK(p, 'الموظفون والرواتب')); } },
    ],
  },
  {
    id: '58-payroll-employees', title: 'الموظفون والرواتب', path: 'payroll/employees', kicker: H,
    segments: [
      { say: 'دي صفحة الموظفين والرواتب.' },
      { say: 'الجدول فيه كل موظف، وراتبه الأساسي، والسلف اللي لسه عليه، وهل حسابه شغال.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'زر سلفة بتسجّل بيه سلفة للموظف، والنظام بيخصمها من مرتباته بعد كده.', do: async (r, p) => { await r.focus(BTN(p, 'سلفة').first()); } },
      { say: 'وزر سجل الرواتب بيوريك كل تغييرات راتبه. وتعديل بيغيّر بياناته. وموظف جديد بيضيف موظف.', do: async (r, p) => { await r.focusAll([BTN(p, 'سجل الرواتب').first(), BTN(p, 'تعديل').first(), BTN(p, 'موظف جديد')]); } },
    ],
  },
  {
    id: '59-payroll-run', title: 'مسير الرواتب', path: 'payroll/1', kicker: H,
    segments: [
      { say: 'دي تفاصيل مسير رواتب شهر واحد.' },
      { say: 'الجدول بيوريك لكل موظف: الراتب الأساسي، والمكافآت، والخصومات، واسترداد السلفة، وصافي الراتب اللي هيستلمه.', do: async (r, p) => { await r.focus(TBL(p)); } },
      { say: 'وقبل الاعتماد تقدر تعدّل المكافآت والخصومات لأي موظف. وبعد الاعتماد والدفع، المسير مبيتعدّلش.', do: async (r, p) => { await r.focus(p.locator('thead').first()); } },
      { say: 'وتقدر تطبع المسير أو تصدّره.', do: async (r, p) => { await r.focusAll([p.getByText('تصدير').first(), p.getByText('طباعة').first()]); } },
    ],
  },
];
