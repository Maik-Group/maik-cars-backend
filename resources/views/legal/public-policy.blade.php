@php
    $arabic = $locale === 'ar';
    $titles = [
        'refund' => $arabic ? 'سياسة الاسترداد' : 'Refund Policy',
        'cancellation' => $arabic ? 'سياسة الإلغاء' : 'Cancellation Policy',
        'contact' => $arabic ? 'التواصل والدعم' : 'Contact and Support',
    ];
    $pages = [
        'refund' => 'refund-policy',
        'cancellation' => 'cancellation-policy',
        'contact' => 'contact',
    ];
    $alternate = route('legal.'.$type.'.'.($arabic ? 'en' : 'ar'));
@endphp
@extends('layouts.legal', [
    'title' => $titles[$type],
    'description' => $titles[$type].' - Maik Cat',
    'lang' => $locale,
    'dir' => $arabic ? 'rtl' : 'ltr',
    'alternateUrl' => $alternate,
    'alternateLabel' => $arabic ? 'English' : 'العربية',
])
@section('content')
    <span class="eyebrow">Maik Cat</span>
    <h1>{{ $titles[$type] }}</h1>
    @if($type !== 'contact')
        <p class="updated">{{ $arabic ? 'تاريخ السريان' : 'Effective date' }}: {{ config('legal.billing_effective_date') }}</p>
    @endif

    @if($type === 'refund')
        @if($arabic)
            <p>توضح هذه السياسة آلية استرداد المبالغ المدفوعة مقابل الباقات والأرصدة الرقمية في تطبيق Maik Cat. لا يبيع التطبيق منتجات مادية للشحن؛ وإنما يقدّم خدمات كتالوج وبحث وتحليل رقمي.</p>
            <h2>1. تسليم المشتريات الرقمية</h2>
            <p>تُضاف الأرصدة وتُفعّل صلاحيات الوصول بعد تأكيد نجاح الدفع. إذا خُصم المبلغ ولم تُقدّم الخدمة أو لم يُضاف الرصيد، تواصل مع الدعم مع ذكر مرجع العملية لنتمكن من التحقق وتصحيح الخطأ.</p>
            <h2>2. كيفية طلب الاسترداد</h2>
            <p>قدّم الطلب عبر <a href="{{ route('legal.contact.ar') }}">صفحة التواصل</a>، مع البريد المرتبط بحسابك وتاريخ الدفع ورقم الإيصال إن توفر والسبب. لا ترسل أرقام البطاقات الكاملة أو كلمات المرور.</p>
            <h2>3. أهلية الاسترداد</h2>
            <p>يُقيّم الطلب وفق القوانين المعمول بها، وشروط العرض عند الدفع، وحالة الخدمة، ومدى استهلاك الأرصدة. يجب الإبلاغ عن الخصم المكرر والأخطاء التقنية في الفوترة. لا تُلغي هذه السياسة الحقوق الإلزامية التي يمنحها القانون للمستهلك، ولا تضمن الموافقة على جميع الطلبات.</p>
            <h2>4. طريقة إعادة المبلغ</h2>
            <p>عند الموافقة، يُعاد المبلغ عادة إلى وسيلة الدفع الأصلية، ويعتمد وقت ظهوره على البنك ومزوّد الدفع. قد تُعدّل الأرصدة أو صلاحيات الوصول المرتبطة بالدفعة المستردة وفق القانون.</p>
            <h2>5. الإلغاء والاعتراضات</h2>
            <p>إلغاء التجديد ليس استرداداً لدفعة سابقة. اقرأ <a href="{{ route('legal.cancellation.ar') }}">سياسة الإلغاء</a>. إذا لم تتعرّف على عملية دفع، تواصل مع الدعم وقد تتاح لك أيضاً حقوق الاعتراض عبر بنكك.</p>
        @else
            <p>This policy covers refunds for Maik Cat digital access plans and credit purchases. The app provides online catalog, search and analysis services, not physical products shipped to buyers.</p>
            <h2>1. Delivery of digital purchases</h2>
            <p>Credits and access are normally activated after payment confirmation. If a payment is charged but the purchased service or credits are missing, please contact support with the transaction reference so we can investigate and correct the issue.</p>
            <h2>2. How to request a refund</h2>
            <p>Use our <a href="{{ route('legal.contact.en') }}">Contact page</a> and provide your account email, purchase date, receipt or payment reference if available, and a brief reason. Never send full card details or passwords.</p>
            <h2>3. Refund eligibility</h2>
            <p>We assess requests under applicable law, the offer shown at checkout, the status of delivery, and whether purchased credits or access have been used. Please report duplicate charges or technical billing errors promptly. Nothing here limits mandatory consumer rights or guarantees that every request will be approved.</p>
            <h2>4. Approved refunds</h2>
            <p>Approved refunds normally go to the original payment method. The bank or payment provider determines when the amount becomes visible. Related digital credits or access may be adjusted or revoked to prevent duplicate use, subject to applicable law.</p>
            <h2>5. Cancellation and disputes</h2>
            <p>Stopping future renewals is different from refunding a past charge. See the <a href="{{ route('legal.cancellation.en') }}">Cancellation Policy</a>. If you do not recognize a charge, contact us and consult your card issuer about any dispute rights.</p>
        @endif
    @elseif($type === 'cancellation')
        @if($arabic)
            <p>توضح هذه السياسة كيفية إلغاء الباقات المتجددة في Maik Cat. ليست جميع الباقات اشتراكات متجددة؛ فشراء الأرصدة الإضافية لمرة واحدة لا يؤدي إلى تجديد تلقائي.</p>
            <h2>1. التجديد التلقائي</h2>
            <p>عندما تكون الباقة متجددة، يجب عرض سعرها وعملتها ودورية الفوترة وشروط التجديد قبل إتمام الشراء. يستمر التجديد ما لم يُوقف وفق شروط العرض.</p>
            <h2>2. طريقة الإلغاء</h2>
            <p>استخدم خيار إلغاء الاشتراك من إدارة الحساب في التطبيق إذا كان متاحاً، أو قدّم طلب إلغاء التجديدات القادمة عبر <a href="{{ route('legal.contact.ar') }}">صفحة التواصل</a> باستخدام البريد المسجل. احتفظ بتأكيد الإلغاء.</p>
            <h2>3. أثر الإلغاء</h2>
            <p>يوقف الإلغاء عادة الفوترة المستقبلية، ولا يعكس دفعة تمت بالفعل. وتخضع مدة الوصول المتبقية والأرصدة غير المستخدمة لشروط الباقة المعروضة عند الشراء وللحقوق التي يكفلها القانون.</p>
            <h2>4. شراء الأرصدة لمرة واحدة</h2>
            <p>لا توجد دفعات دورية لإلغاء عملية شراء الأرصدة لمرة واحدة. لطلبات استرداد مبلغ الشراء راجع <a href="{{ route('legal.refund.ar') }}">سياسة الاسترداد</a>.</p>
        @else
            <p>This policy explains how to cancel Maik Cat recurring plans. Not all purchases renew: separate one-time digital credit packages do not create recurring charges.</p>
            <h2>1. Automatic renewal</h2>
            <p>When a plan renews automatically, its price, currency, billing interval and renewal conditions should be disclosed before checkout. It continues renewing unless canceled under the displayed offer terms.</p>
            <h2>2. How to cancel</h2>
            <p>Use the account subscription-management cancellation option if available, or contact support through the <a href="{{ route('legal.contact.en') }}">Contact page</a> from your registered email to request an end to future renewals. Keep the cancellation confirmation.</p>
            <h2>3. Effect of cancellation</h2>
            <p>Cancellation normally stops future charges rather than reversing a payment already completed. Remaining prepaid access and unused credits are governed by the terms shown at purchase and mandatory legal rights.</p>
            <h2>4. One-time credits</h2>
            <p>One-time credit packages do not have future renewals to cancel. For past charges, see the <a href="{{ route('legal.refund.en') }}">Refund Policy</a>.</p>
        @endif
    @elseif($type === 'contact')
        <p>{{ $arabic ? 'للمساعدة بشأن الحساب والشراء والأرصدة المفقودة والإلغاء والاسترداد والخصوصية، استخدم بيانات التواصل التالية.' : 'For help with accounts, payments, missing credits, cancellations, refunds or privacy requests, use these contact details.' }}</p>
        <h2>{{ $arabic ? 'بيانات النشاط' : 'Business details' }}</h2>
        <p>{{ $arabic ? 'مشغّل الخدمة' : 'Service operator' }}: <strong>{{ config('legal.operator_name', 'Maik Cat') }}</strong></p>
        @if(config('legal.operator_address'))
            <p>{{ $arabic ? 'عنوان النشاط' : 'Business address' }}: {{ config('legal.operator_address') }}</p>
        @endif
        @if(config('legal.support_email'))
            <p>{{ $arabic ? 'البريد الإلكتروني للدعم' : 'Support email' }}: <a href="mailto:{{ config('legal.support_email') }}">{{ config('legal.support_email') }}</a></p>
        @endif
        @if(config('legal.support_phone'))
            <p>{{ $arabic ? 'هاتف الدعم' : 'Support phone' }}: <a href="tel:{{ config('legal.support_phone') }}">{{ config('legal.support_phone') }}</a></p>
        @endif
        @unless(config('legal.support_email') || config('legal.support_phone'))
            <div class="notice">{{ $arabic ? 'يجب على صاحب المشروع إضافة وسيلة تواصل فعالة قبل تقديم الموقع إلى Stripe.' : 'The operator must configure a working support contact before submitting this site to Stripe.' }}</div>
        @endunless
        <h2>{{ $arabic ? 'معلومات الطلب' : 'Information for support' }}</h2>
        <p>{{ $arabic ? 'اذكر بريد حسابك وتاريخ الدفع ومرجع العملية إن توفر، ولا ترسل كلمة مرورك أو بيانات البطاقة الكاملة.' : 'Include your account email, payment date and payment reference when relevant. Do not send passwords or full card details.' }}</p>
    @endif

    <div class="contact-card">
        <h2>{{ $arabic ? 'الروابط المرتبطة' : 'Related pages' }}</h2>
        <ul>
            <li><a href="{{ route('legal.privacy.'.$locale) }}">{{ $arabic ? 'سياسة الخصوصية' : 'Privacy Policy' }}</a></li>
            <li><a href="{{ route('legal.terms.'.$locale) }}">{{ $arabic ? 'شروط الاستخدام' : 'Terms of Use' }}</a></li>
            <li><a href="{{ route('legal.refund.'.$locale) }}">{{ $arabic ? 'سياسة الاسترداد' : 'Refund Policy' }}</a></li>
            <li><a href="{{ route('legal.cancellation.'.$locale) }}">{{ $arabic ? 'سياسة الإلغاء' : 'Cancellation Policy' }}</a></li>
            <li><a href="{{ route('legal.contact.'.$locale) }}">{{ $arabic ? 'التواصل والدعم' : 'Contact and Support' }}</a></li>
        </ul>
    </div>
@endsection
