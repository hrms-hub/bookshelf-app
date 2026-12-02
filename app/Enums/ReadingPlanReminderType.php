<?php

namespace App\Enums;

enum ReadingPlanReminderType: string
{
    case BeforeThreeDays = 'before_3_days';
    case OnDueDate = 'on_due_date';
    case AfterThreeDays = 'after_3_days';

    public function title(): string
    {
        return match ($this) {
            self::BeforeThreeDays => '読書期限3日前',
            self::OnDueDate => '読書期限当日',
            self::AfterThreeDays => '読書期限3日超過',
        };
    }

    public function timing(): string
    {
        return match ($this) {
            self::BeforeThreeDays => 'three_days_before',
            self::OnDueDate => 'on_due_date',
            self::AfterThreeDays => 'three_days_after',
        };
    }

    public function body(string $bookTitle): string
    {
        return match ($this) {
            self::BeforeThreeDays => "『{$bookTitle}』の読書期限まであと3日です。",
            self::OnDueDate => "『{$bookTitle}』の読書期限は本日です。",
            self::AfterThreeDays => "『{$bookTitle}』の読書期限を3日過ぎています。",
        };
    }
}
