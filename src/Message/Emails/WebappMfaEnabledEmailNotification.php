<?php

namespace App\Message\Emails;

use App\Entity\Main\User;
use App\Message\AsyncMessage;
use App\Message\EmailFromTemplate;

class WebappMfaEnabledEmailNotification extends EmailFromTemplate implements AsyncMessage {
    public function __construct(User $user) {
        parent::__construct('webapp_mfa_enabled', $user);
    }
}
