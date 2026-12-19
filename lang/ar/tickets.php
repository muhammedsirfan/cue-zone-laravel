<?php

declare(strict_types=1);

return [
    'status' => [
        'received' => 'تم الاستلام',
        'diagnosed' => 'تم الفحص',
        'in_repair' => 'قيد الإصلاح',
        'ready' => 'جاهز للاستلام',
        'delivered' => 'تم التسليم',
        'on_hold' => 'معلّق',
        'cancelled' => 'ملغى',
    ],
    'status_page' => [
        'title' => 'حالة الخدمة',
        'verify_title' => 'تأكيد هويتك',
        'verify_help' => 'أدخل رقم الهاتف الذي قدّمته للمحل عند تسليم هذا الجهاز.',
        'phone' => 'رقم الهاتف',
        'submit' => 'عرض الحالة',
        'mismatch' => 'هذا الرقم لا يطابق سجلاتنا لهذا الجهاز.',
        'too_many' => 'محاولات كثيرة جدًا. حاول مرة أخرى بعد :minutes دقيقة.',
        'no_visits' => 'لا توجد زيارات صيانة لهذا الجهاز بعد.',
        'ticket' => 'التذكرة',
        'received_on' => 'تاريخ الاستلام',
        'expected' => 'الموعد المتوقع',
        'estimate' => 'التكلفة التقديرية',
        'amount_due' => 'المبلغ',
        'problem' => 'المشكلة المبلّغ عنها',
        'history' => 'التحديثات',
        'contact' => 'لديك سؤال؟ اتصل بالمحل',
        'language' => 'English',
    ],
    'message' => [
        'diagnosed' => ':shop: تم فحص جهازك :device (تذكرة :number). التكلفة التقديرية: :amount. تابع الحالة: :link',
        'ready' => ':shop: جهازك :device (تذكرة :number) جاهز للاستلام. المبلغ: :amount. تابع الحالة: :link',
        'delivered' => ':shop: تم تسليم جهازك :device (تذكرة :number). شكرًا لك!',
        'cancelled' => ':shop: تم إلغاء التذكرة :number لجهازك :device. يرجى التواصل معنا للتفاصيل.',
        'subject' => ':shop: التذكرة :number — :status',
        'track' => 'تابع حالة الصيانة',
    ],
];
