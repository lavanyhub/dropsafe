<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Core\Totp;
use DropSafe\Service\Preflight;

/** The agent, experiments and tracking, security and settings. */
final class AdminOpsController extends AdminController
{
    public function agent(): Response
    {
        return $this->guard(function (int $admin): Response {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if ($this->post('do') === 'run') {
                    if (!$this->app->limiter->allow('agent', 6, 3600)) {
                        $this->flash('The agent can run six times an hour.');
                    } else {
                        $this->app->agent->run();
                        $this->app->audit->log($admin, 'agent.run', '', '', $this->ip());
                    }
                } else {
                    $approve = $this->post('do') === 'approve';
                    $this->flash($this->app->agent->decide((int) $this->post('id'), $approve, $admin, $this->ip()));
                }

                return Response::redirect($this->post('back') === 'overview' ? '/admin' : '/admin/agent');
            }

            return $this->admin('agent', 'Agent', [
                'runs' => $this->app->db->all('SELECT * FROM agent_runs ORDER BY id DESC LIMIT 10'),
                'actions' => $this->app->db->all(
                    "SELECT a.*, m.email FROM agent_actions a LEFT JOIN admins m ON m.id = a.decided_by
                     ORDER BY a.status = 'proposed' DESC, a.id DESC LIMIT 40"
                ),
                'live' => $this->app->config->has('ANTHROPIC_API_KEY'),
            ]);
        });
    }

    public function real(): Response
    {
        return $this->guard(fn (): Response => $this->admin('real', 'Real data', [
            'ready' => $this->app->real->ready(), 'source' => $this->app->real->source(), 'speed' => $this->app->real->speed(),
            'report' => $this->app->real->ready() ? $this->app->real->report() : [],
        ]));
    }

    public function training(): Response
    {
        return $this->guard(fn (): Response => $this->admin('training', 'Training', [
            'ready' => $this->app->real->ready(), 'model' => $this->app->real->risk->model, 'riskiest' => $this->app->real->riskiest(), 'risk' => $this->app->real->risk,
        ]));
    }

    public function growth(): Response
    {
        return $this->guard(fn (): Response => $this->admin('growth', 'Tests and tracking', [
            'tests' => [
                ['Product page: dispatch promise', 'No promise', '"Leaves within 2 working days"', $this->app->experiment->result('pdp_delivery_promise')],
                ['Checkout: show the prepaid saving', 'Plain choice', '"Save ₹X when you pay now"', $this->app->experiment->result('checkout_prepaid_saving')],
            ],
            'recon' => $this->app->reconciler->report(),
            'vitals' => $this->app->reports->vitals(),
        ]));
    }

    public function security(): Response
    {
        return $this->guard(function (int $admin): Response {
            $row = $this->app->db->one('SELECT * FROM admins WHERE id = ?', [$admin]);
            $session = $this->app->session;
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $secret = (string) $session->get('new_totp', '');
                $step = $secret !== '' ? Totp::verify($secret, $this->post('code')) : null;
                if ($step !== null && $row['totp_secret'] === null) {
                    $this->app->db->run('UPDATE admins SET totp_secret = ?, totp_last = ? WHERE id = ?', [$secret, $step, $admin]);
                    $session->set('new_totp', null);
                    $session->regenerate();
                    $this->app->audit->log($admin, 'security.2fa_on', '', '', $this->ip());
                    $this->flash('Two-step sign-in is on.');
                } else {
                    $this->flash('That code did not match. Check the clock on your phone and try the next code.');
                }

                return Response::redirect('/admin/security');
            }
            if ($row['totp_secret'] === null && $session->get('new_totp') === null) {
                $session->set('new_totp', Totp::newSecret());
            }

            return $this->admin('security', 'Security', [
                'on' => $row['totp_secret'] !== null, 'secret' => (string) $session->get('new_totp', ''), 'email' => $row['email'],
                'log' => $this->app->db->all(
                    'SELECT l.*, a.email FROM audit_log l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 40'
                ),
            ]);
        });
    }

    public function settings(): Response
    {
        return $this->guard(fn (): Response => $this->admin('settings', 'Connections', [
            'checks' => (new Preflight($this->app))->run(),
            'queue' => $this->app->db->all(
                'SELECT topic, COALESCE(SUM(sent_at IS NOT NULL), 0) sent, COALESCE(SUM(sent_at IS NULL AND attempts < 6), 0) waiting,
                 COALESCE(SUM(sent_at IS NULL AND attempts >= 6), 0) failed, MAX(last_error) error FROM outbox GROUP BY topic'
            ),
        ]));
    }
}
