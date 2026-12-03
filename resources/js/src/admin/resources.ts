export type AdminFieldType = 'text' | 'email' | 'number' | 'date' | 'time' | 'textarea' | 'json' | 'seat-layout' | 'select' | 'password' | 'file';

export interface AdminField {
    name: string;
    label: string;
    type?: AdminFieldType;
    required?: boolean;
    nullable?: boolean;
    helperText?: string;
    options?: { value: string; label: string }[];
    defaultValue?: string | number;
}

export interface AdminResource {
    key: string;
    title: string;
    endpoint: string;
    primaryKey: string;
    fields: AdminField[];
    columns: string[];
    deactivateLabel?: string;
}

const activeStatus = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

const accountStatus = [
    ...activeStatus,
    { value: 'suspended', label: 'Suspended' },
];

export const adminResources: AdminResource[] = [
    {
        key: 'users',
        title: 'Users',
        endpoint: 'users',
        primaryKey: 'user_id',
        columns: ['name', 'email', 'phone', 'role', 'status'],
        fields: [
            { name: 'name', label: 'Full name', required: true },
            { name: 'email', label: 'Email', type: 'email', required: true },
            { name: 'phone', label: 'Phone', nullable: true },
            {
                name: 'role',
                label: 'Role',
                type: 'select',
                required: true,
                defaultValue: 'customer',
                options: [
                    { value: 'customer', label: 'Customer' },
                    { value: 'staff', label: 'Staff' },
                    { value: 'cinema_manager', label: 'Cinema manager' },
                ],
            },
            { name: 'password', label: 'Password', type: 'password', helperText: 'At least 8 characters, including uppercase, a number, and a symbol. Leave blank when editing to keep the current password.' },
            { name: 'password_confirmation', label: 'Confirm password', type: 'password', helperText: 'Enter the same password again.' },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'inactive', options: accountStatus },
        ],
    },
    {
        key: 'staff',
        title: 'Staff accounts',
        endpoint: 'staff',
        primaryKey: 'user_id',
        columns: ['name', 'email', 'phone', 'role', 'status'],
        fields: [
            { name: 'name', label: 'Full name', required: true },
            { name: 'email', label: 'Email', type: 'email', required: true },
            { name: 'phone', label: 'Phone', nullable: true },
            { name: 'password', label: 'Password', type: 'password', helperText: 'At least 8 characters, including uppercase, a number, and a symbol. Leave blank when editing to keep the current password.' },
            { name: 'password_confirmation', label: 'Confirm password', type: 'password', helperText: 'Enter the same password again.' },
            {
                name: 'role',
                label: 'Role',
                type: 'select',
                defaultValue: 'staff',
                options: [
                    { value: 'staff', label: 'Staff' },
                    { value: 'cinema_manager', label: 'Cinema manager' },
                ],
            },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'inactive', options: accountStatus },
        ],
    },
    {
        key: 'theaters',
        title: 'Theaters',
        endpoint: 'theaters',
        primaryKey: 'theater_id',
        columns: ['name', 'city', 'address', 'contact', 'status'],
        fields: [
            { name: 'name', label: 'Theater name', required: true },
            { name: 'city', label: 'City', required: true },
            { name: 'address', label: 'Address', required: true },
            { name: 'contact', label: 'Contact', nullable: true },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
    {
        key: 'auditoriums',
        title: 'Auditoriums',
        endpoint: 'auditoriums',
        primaryKey: 'aud_id',
        columns: ['name', 'theater_id', 'capacity', 'status'],
        fields: [
            { name: 'theater_id', label: 'Theater ID', type: 'number', required: true, helperText: 'Choose an existing active theater.' },
            { name: 'name', label: 'Auditorium name', required: true },
            { name: 'capacity', label: 'Capacity', type: 'number', required: true },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
    {
        key: 'seating-layouts',
        title: 'Seating layouts',
        endpoint: 'seating-layouts',
        primaryKey: 'layout_id',
        columns: ['layout_name', 'aud_id', 'version', 'status'],
        fields: [
            { name: 'aud_id', label: 'Auditorium ID', type: 'number', required: true },
            { name: 'layout_name', label: 'Layout name', required: true },
            {
                name: 'layout_data',
                label: 'Visual seat grid',
                type: 'seat-layout',
                required: true,
                defaultValue: '{\n  "rows": [\n    { "label": "A", "seats": [1, 2, 3, 4] }\n  ]\n}',
                helperText: 'Version numbers are assigned automatically. The generated seats must match the auditorium capacity.',
            },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
    {
        key: 'seats',
        title: 'Seats',
        endpoint: 'seats',
        primaryKey: 'seat_id',
        columns: ['aud_id', 'row_label', 'seat_number', 'seat_type', 'status'],
        fields: [
            { name: 'aud_id', label: 'Auditorium ID', type: 'number', required: true },
            { name: 'row_label', label: 'Row label', required: true },
            { name: 'seat_number', label: 'Seat number', type: 'number', required: true },
            { name: 'seat_type', label: 'Seat type', required: true, defaultValue: 'standard' },
            {
                name: 'status',
                label: 'Status',
                type: 'select',
                defaultValue: 'available',
                options: [
                    { value: 'active', label: 'Active' },
                    { value: 'available', label: 'Available' },
                    { value: 'blocked', label: 'Blocked' },
                    { value: 'inactive', label: 'Inactive' },
                ],
            },
        ],
    },
    {
        key: 'movies',
        title: 'Movies',
        endpoint: 'movies',
        primaryKey: 'movie_id',
        columns: ['title', 'genre', 'language', 'duration', 'rating', 'status'],
        fields: [
            { name: 'title', label: 'Title', required: true },
            { name: 'description', label: 'Description', type: 'textarea', nullable: true },
            { name: 'genre', label: 'Genre', nullable: true },
            { name: 'cast', label: 'Cast', type: 'textarea', nullable: true },
            { name: 'language', label: 'Language', required: true },
            { name: 'duration', label: 'Duration (minutes)', type: 'number', required: true },
            { name: 'rating', label: 'Rating', nullable: true },
            { name: 'poster', label: 'Poster image', type: 'file', helperText: 'JPEG or PNG, maximum 2 MB.' },
            { name: 'trailer_url', label: 'Trailer URL', type: 'text', nullable: true },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
    {
        key: 'shows',
        title: 'Shows',
        endpoint: 'shows',
        primaryKey: 'show_id',
        columns: ['movie_id', 'aud_id', 'show_date', 'start_time', 'language', 'status'],
        fields: [
            { name: 'movie_id', label: 'Movie ID', type: 'number', required: true },
            { name: 'aud_id', label: 'Auditorium ID', type: 'number', required: true },
            { name: 'show_type', label: 'Show type', required: true, defaultValue: '2D' },
            { name: 'show_date', label: 'Show date', type: 'date', required: true },
            { name: 'start_time', label: 'Start time', type: 'time', required: true },
            { name: 'language', label: 'Language', required: true },
            {
                name: 'status',
                label: 'Status',
                type: 'select',
                defaultValue: 'scheduled',
                options: [
                    { value: 'scheduled', label: 'Scheduled' },
                    { value: 'cancelled', label: 'Cancelled' },
                    { value: 'completed', label: 'Completed' },
                ],
            },
        ],
    },
    {
        key: 'ticket-types',
        title: 'Ticket categories',
        endpoint: 'ticket-types',
        primaryKey: 'type_id',
        columns: ['name', 'show_id', 'price', 'quantity_total', 'quantity_remaining'],
        fields: [
            { name: 'show_id', label: 'Show ID', type: 'number', required: true },
            { name: 'name', label: 'Category name', required: true },
            { name: 'price', label: 'Price', type: 'number', required: true },
            { name: 'quantity_total', label: 'Total quantity', type: 'number', required: true },
            { name: 'quantity_remaining', label: 'Remaining quantity', type: 'number', required: true },
        ],
    },
    {
        key: 'promotions',
        title: 'Promotions',
        endpoint: 'promotions',
        primaryKey: 'promotion_id',
        columns: ['code', 'discount_type', 'discount_value', 'start_date', 'expiry_date', 'usage_limit', 'status'],
        fields: [
            { name: 'code', label: 'Promotion code', required: true, helperText: 'Letters, numbers, dashes and underscores; saved uppercase.' },
            {
                name: 'discount_type',
                label: 'Discount type',
                type: 'select',
                required: true,
                defaultValue: 'percentage',
                options: [
                    { value: 'percentage', label: 'Percentage' },
                    { value: 'fixed', label: 'Fixed amount' },
                ],
            },
            { name: 'discount_value', label: 'Discount value', type: 'number', required: true },
            { name: 'start_date', label: 'Start date', type: 'date', required: true },
            { name: 'expiry_date', label: 'Expiry date', type: 'date', required: true },
            { name: 'usage_limit', label: 'Usage limit', type: 'number', nullable: true, helperText: 'Leave blank for unlimited use.' },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
    {
        key: 'cancellation-policies',
        title: 'Cancellation policies',
        endpoint: 'cancellation-policies',
        primaryKey: 'policy_id',
        columns: ['policy_name', 'minimum_notice_hours', 'fee_type', 'fee_value', 'status'],
        fields: [
            { name: 'policy_name', label: 'Policy name', required: true },
            { name: 'minimum_notice_hours', label: 'Minimum notice (hours)', type: 'number', required: true },
            {
                name: 'fee_type',
                label: 'Fee type',
                type: 'select',
                required: true,
                defaultValue: 'none',
                options: [
                    { value: 'none', label: 'No fee' },
                    { value: 'fixed', label: 'Fixed' },
                    { value: 'amount', label: 'Fixed amount (legacy)' },
                    { value: 'percentage', label: 'Percentage' },
                    { value: 'percent', label: 'Percentage (legacy)' },
                ],
            },
            { name: 'fee_value', label: 'Fee value', type: 'number', required: true },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
    {
        key: 'rescheduling-policies',
        title: 'Rescheduling policies',
        endpoint: 'rescheduling-policies',
        primaryKey: 'policy_id',
        columns: ['policy_name', 'minimum_notice_hours', 'status'],
        fields: [
            { name: 'policy_name', label: 'Policy name', required: true },
            { name: 'minimum_notice_hours', label: 'Minimum notice (hours)', type: 'number', required: true },
            { name: 'status', label: 'Status', type: 'select', defaultValue: 'active', options: activeStatus },
        ],
    },
];
