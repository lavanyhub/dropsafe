<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\Returns;

/** Staff can approve a pickup. Only the owner can send money back. */
final class AdminReturnsController extends AdminController
{
    public function returns(): Response
    {
        return $this->guard(function (int $admin): Response {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                return $this->admin('returns', 'Returns', ['rows' => $this->app->returns->queue(), 'reasons' => Returns::REASONS]);
            }
            $id = (int) $this->post('id');
            $do = $this->post('do');
            if ($do === 'settle' && !$this->isOwner($admin)) {
                return $this->refuse();
            }
            $good = [];
            foreach ($_POST as $key => $value) {
                if (preg_match('/^good_(\d{1,9})$/', (string) $key, $m) === 1) {
                    $good[(int) $m[1]] = (int) $value;
                }
            }
            $problem = 'That return has already moved on.';
            try {
                $done = match ($do) {
                    'approve' => $this->app->returns->approve($id, $this->app->courier),
                    'reject' => $this->app->returns->reject($id),
                    'settle' => $this->app->returns->settle($id, $good, $this->post('reference')),
                    default => false,
                };
            } catch (CheckoutError $e) {
                [$done, $problem] = [false, $e->getMessage()];
            } catch (\RuntimeException $e) {
                error_log("Return $do: " . $e->getMessage());
                [$done, $problem] = [false, 'The courier did not accept this. Check the address and the courier settings.'];
            }
            $this->app->audit->log($admin, "return.$do", (string) $id, $done ? 'done' : 'refused', $this->ip());
            $this->flash($done ? 'Return updated.' : $problem);

            return Response::redirect('/admin/returns');
        });
    }
}
