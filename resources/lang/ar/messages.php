<?php

declare(strict_types=1);

return [
    'dependency_without_trait' => 'لا يمكن أن يعتمد الإشعار إلا على نموذج يستخدم :trait، حتى يؤدي حذفه إلى حذف الإشعار. أضفه إلى [:model]، أو اضبط pharaonic.notification-dependencies.all_models على true.',
    'unsaved_dependency' => 'لا يمكن أن يعتمد الإشعار على نموذج [:model] غير محفوظ. احفظه أولًا.',
    'dependencies_not_array' => 'يجب أن تُرجع :notification::dependencies() مصفوفة من النماذج.',
    'dependency_not_model' => 'يجب ألا تُرجع :notification::dependencies() إلا نماذج Eloquent، لكنها أرجعت [:type].',
    'invalid_key' => 'لا يمكن أن يعتمد الإشعار إلا على نموذج [:model] مفتاحه الأساسي عدد صحيح أو نص غير فارغ.',
    'type_too_long' => 'نوع الربط (morph type) للاعتمادية [:model] أطول من :limit حرفًا.',
    'key_too_long' => 'المفتاح الأساسي للاعتمادية [:model] أطول من :limit حرفًا.',
    'notification_without_key' => 'الإشعار المحفوظ ليس له مفتاح أساسي صالح.',
    'notification_on_other_connection' => 'حُفظ الإشعار على الاتصال [:connection]، لكن الاعتماديات لا تُحذف إلا على [:expected]، وهو اتصال :class. لا يُدعم مُستقبِل إشعارات له اتصال خاص به.',
    'stored_notification_missing' => 'لم تُرجع قناة قاعدة البيانات الإشعار المحفوظ لـ [:notification]، لذا لا يمكن ربط اعتمادياته به.',
    'notifications_table_missing' => 'تحتاج pharaonic/laravel-notification-dependencies إلى الجدول [:notifications] أولًا. شغّل "php artisan notifications:table"، ثم "php artisan vendor:publish --tag=notification-dependencies-migrations" حتى يعمل هذا الترحيل بعد إنشاء ذلك الجدول، ثم شغّل الترحيل مرة أخرى.',
    'table_exists' => 'الجدول [:table] موجود بالفعل، لذا لا تستطيع pharaonic/laravel-notification-dependencies إنشاءه. اضبط pharaonic.notification-dependencies.table على اسم آخر، أو انقل الجدول الموجود.',
];
