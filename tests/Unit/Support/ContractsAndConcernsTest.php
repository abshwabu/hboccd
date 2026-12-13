<?php

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;

final class SampleDocumentModel extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    protected $table = 'sample_documents';

    protected $guarded = [];

    public function toPrintData(): array
    {
        return [
            'document_no' => $this->getAttribute('document_no'),
            'status' => $this->getAttribute('status'),
        ];
    }

    public function printTemplate(): string
    {
        return 'documents.sample';
    }
}

it('exposes Printable contract methods', function (): void {
    $doc = new SampleDocumentModel([
        'document_no' => 'INV-SH-00001',
        'status' => 'draft',
    ]);

    expect($doc)->toBeInstanceOf(Printable::class)
        ->and($doc->printTemplate())->toBe('documents.sample')
        ->and($doc->toPrintData())->toBe([
            'document_no' => 'INV-SH-00001',
            'status' => 'draft',
        ]);
});

it('provides unit-test-ready signatures for BelongsToBranch, Auditable, and PostableDocument', function (): void {
    $draft = new SampleDocumentModel(['status' => 'draft']);
    $posted = new SampleDocumentModel(['status' => 'posted']);
    $reversed = new SampleDocumentModel(['status' => 'reversed']);

    expect($draft->getBranchColumn())->toBe('branch_id')
        ->and($draft->getQualifiedBranchColumn())->toBe('sample_documents.branch_id')
        ->and($draft->auditableEvents())->toBe(['created', 'updated', 'approved', 'posted', 'reversed'])
        ->and($draft->auditExcludedAttributes())->toBe(['updated_at'])
        ->and($draft->shouldAudit())->toBeTrue()
        ->and($draft->isPosted())->toBeFalse()
        ->and($draft->isReversed())->toBeFalse()
        ->and($draft->isImmutable())->toBeFalse()
        ->and($draft->canBePosted())->toBeTrue()
        ->and($posted->isPosted())->toBeTrue()
        ->and($posted->isImmutable())->toBeTrue()
        ->and($posted->canBePosted())->toBeFalse()
        ->and($reversed->isReversed())->toBeTrue()
        ->and($reversed->isImmutable())->toBeTrue()
        ->and($reversed->canBePosted())->toBeFalse();
});
