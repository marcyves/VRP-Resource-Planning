@props(['active' => 'reports'])

<x-module-tabs :tabs="[
    ['href' => route('treasury.expenses.index'), 'label' => __('messages.expense_reports'), 'active' => $active === 'reports', 'icon' => 'cart'],
    ['href' => route('treasury.expenses.categories'), 'label' => __('messages.expense_categories'), 'active' => $active === 'categories', 'icon' => 'layers'],
]" />
