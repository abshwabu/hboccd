<?php

namespace App\Modules\Hr\Filament\Resources;

use App\Modules\Hr\Filament\Resources\EmployeeResource\Pages;
use App\Modules\Hr\Models\Employee;
use App\Support\BranchOptions;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'HR';

    protected static ?string $navigationLabel = 'Employees';

    protected static ?string $slug = 'employees';

    protected static ?int $navigationSort = 11;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Employee Profile')
                ->schema([
                    Forms\Components\TextInput::make('full_name')
                        ->label('Full Name')
                        ->required()
                        ->maxLength(160)
                        ->live(onBlur: true)
                        ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                            if (blank($state) || filled($get('employee_no'))) {
                                return;
                            }

                            $set('employee_no', CodeGenerator::fromName($state, 40, 'employees', 'employee_no'));
                        }),
                    Forms\Components\TextInput::make('employee_no')
                        ->label('Employee No')
                        ->required()
                        ->maxLength(40)
                        ->unique(table: 'employees', column: 'employee_no', ignoreRecord: true)
                        ->helperText('Auto-generated from full name. You can edit it.'),
                    Forms\Components\TextInput::make('position')
                        ->label('Position / Job Title')
                        ->required()
                        ->maxLength(120),
                    Forms\Components\Select::make('department')
                        ->label('Department')
                        ->options([
                            'Operations' => 'Operations',
                            'Warehouse' => 'Warehouse',
                            'Sales & Distribution' => 'Sales & Distribution',
                            'Fleet & Logistics' => 'Fleet & Logistics',
                            'Finance & Accounting' => 'Finance & Accounting',
                            'HR & Admin' => 'HR & Admin',
                            'Security' => 'Security',
                        ])
                        ->searchable()
                        ->required(),
                    Forms\Components\DatePicker::make('hire_date')
                        ->label('Hire Date')
                        ->default(now()->toDateString())
                        ->required(),
                    Forms\Components\Select::make('contract_type')
                        ->label('Contract Type')
                        ->options([
                            'permanent' => 'Permanent',
                            'contract' => 'Contract',
                            'probation' => 'Probation',
                            'casual' => 'Casual / Daily',
                        ])
                        ->default('permanent')
                        ->required(),
                    Forms\Components\Select::make('status')
                        ->label('Employment Status')
                        ->options([
                            Employee::STATUS_ACTIVE => 'Active',
                            Employee::STATUS_ON_LEAVE => 'On Leave',
                            Employee::STATUS_TERMINATED => 'Terminated',
                        ])
                        ->default(Employee::STATUS_ACTIVE)
                        ->required(),
                    Forms\Components\Select::make('user_id')
                        ->label('Linked ERP User (Optional)')
                        ->options(static fn (): array => BranchOptions::users())
                        ->searchable()
                        ->nullable(),
                ])
                ->columns(2),
            Forms\Components\Section::make('Compensation & Banking')
                ->schema([
                    Forms\Components\TextInput::make('base_salary')
                        ->label('Monthly Base Salary (ETB)')
                        ->numeric()
                        ->minValue(0)
                        ->default('0.00')
                        ->required(),
                    Forms\Components\TextInput::make('bank_account_ref')
                        ->label('Salary Bank Account / Ref')
                        ->maxLength(120),
                    Forms\Components\TextInput::make('pension_no')
                        ->label('Pension / TIN No')
                        ->maxLength(80),
                    Forms\Components\TextInput::make('id_number')
                        ->label('National / Kebele ID No')
                        ->maxLength(80),
                ])
                ->columns(2),
            Forms\Components\Section::make('Contact & Emergency Info')
                ->schema([
                    Forms\Components\TextInput::make('phone')
                        ->label('Phone Number')
                        ->tel()
                        ->maxLength(40),
                    Forms\Components\TextInput::make('address')
                        ->label('Address')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('emergency_contact_name')
                        ->label('Emergency Contact Name')
                        ->maxLength(120),
                    Forms\Components\TextInput::make('emergency_contact_phone')
                        ->label('Emergency Contact Phone')
                        ->tel()
                        ->maxLength(40),
                ])
                ->columns(2)
                ->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee_no')
                    ->label('Emp #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('full_name')
                    ->label('Full Name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('position')
                    ->searchable(),
                Tables\Columns\TextColumn::make('department')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('base_salary')
                    ->label('Base Salary (ETB)')
                    ->numeric(decimalPlaces: 2)
                    ->sortable()
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        Employee::STATUS_ACTIVE => 'success',
                        Employee::STATUS_ON_LEAVE => 'warning',
                        Employee::STATUS_TERMINATED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('phone')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('hire_date')
                    ->date()
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('full_name')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        Employee::STATUS_ACTIVE => 'Active',
                        Employee::STATUS_ON_LEAVE => 'On Leave',
                        Employee::STATUS_TERMINATED => 'Terminated',
                    ]),
                Tables\Filters\SelectFilter::make('department')
                    ->options([
                        'Operations' => 'Operations',
                        'Warehouse' => 'Warehouse',
                        'Sales & Distribution' => 'Sales & Distribution',
                        'Fleet & Logistics' => 'Fleet & Logistics',
                        'Finance & Accounting' => 'Finance & Accounting',
                        'HR & Admin' => 'HR & Admin',
                        'Security' => 'Security',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
