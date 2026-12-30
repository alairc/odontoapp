<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Contracts\Authorization\GrantedPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Application\Authorization\FinancialScope;
use OdontoApp\Reporting\Application\Authorization\OwnNumbersRule;
use Tests\Support\IdentityAccess\Members;

/* The Professional's own financial numbers without the key (RN-REL-003). */

mutates(OwnNumbersRule::class);

test('RN-REL-003: the rule lets only a Professional through, only to their own financial numbers', function (): void {
    $rule = new OwnNumbersRule;
    $financial = new Permission('reports.financial');
    $professional = Members::actor(Members::professional());
    $collaborator = Members::actor(Members::collaborator());
    $own = new FinancialScope($professional->userId);
    $none = new GrantedPermissions([]);

    expect($rule->allows($professional, $financial, $own, $none))->toBeTrue()
        ->and($rule->allows($professional, $financial, new FinancialScope(null), $none))->toBeFalse()
        ->and($rule->allows($professional, $financial, new FinancialScope($collaborator->userId), $none))->toBeFalse()
        ->and($rule->allows($collaborator, $financial, new FinancialScope($collaborator->userId), $none))->toBeFalse()
        ->and($rule->allows($professional, new Permission('reports.view'), $own, $none))->toBeFalse()
        ->and($rule->allows($professional, $financial, new class($professional->userId)
        {
            public function __construct(public object $responsibleId) {}
        }, $none))->toBeFalse();
});
