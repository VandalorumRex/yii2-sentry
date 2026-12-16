<?php

namespace pekopt\yii2sentry\enum;

class SpanOpEnum
{
    public const CUSTOM = 'custom';
    public const DB_TRANSACTION = 'db.transaction';
    public const DB_QUERY = 'db.query';
    public const DB_CONNECTION = 'db.connection';
}
