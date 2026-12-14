<?php
namespace App\Model\Audit;

use App\Enums\AuditedEvent;
use Symfony\Contracts\Service\Attribute\Required;

trait AuditAware {
    /** @var Audit */
    protected $audit;

    #[Required]
    public function setAudit(Audit $audit) {
        $this->audit = $audit;
    }

    public function auditEntry(AuditedEvent $event): AuditEntryBuilder {
        return $this->audit->newEntry($event);
    }
}
