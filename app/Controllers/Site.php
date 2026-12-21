<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use Dompdf\Dompdf;

abstract class Site extends BaseController
{
    protected function page($title, $template, $data = [])
    {
        $this->response->setHeader('Cache-Control', 'private, no-store');
        $html = view('includes/layout', ['title' => $title,'template' => $template,'data' => $data]);
        $prefix = rtrim(parse_url(base_url(), PHP_URL_PATH) ?: '', '/');
        return preg_replace('~(href|src|action)="/(?!/)~', '$1="'.$prefix.'/', $html);
    }
    protected function record($table, $id)
    {
        return db_connect()->table($table)->where('id', $id)->get()->getRowArray() ?? throw PageNotFoundException::forPageNotFound();
    }
    protected function done($url, $message)
    {
        return redirect()->to(base_url(ltrim($url, '/')))->with('notice', $message);
    }
    protected function invalid($url)
    {
        return $this->formErrors($url, $this->validator->getErrors());
    }
    protected function fieldError(string $url, string $field, string $message)
    {
        return $this->formErrors($url, [$field=>$message]);
    }
    private function formErrors(string $url, array $errors)
    {
        session()->setFlashdata('errors', $errors);
        $safe = $this->request->getPost(['name','description','category','daily_rate','total_stock','fullname','email','phone','emergency','quantity','type','reason']);
        if (isset($safe['name'])) $safe['active'] = $this->request->getPost('active') ?? '0';
        session()->setFlashdata('safe', array_filter($safe, static fn ($v) => is_string($v) && strlen($v) <= 16000));
        if (str_starts_with($url, '/management/rentals/')) {
            return redirect()->to(base_url(ltrim($url, '/')))->with('error', implode(' ', $errors));
        }
        return $this->done($url, implode(' ', $errors));
    }
    protected function changeRental($action, array $args, $url, $message)
    {
        try {
            $result = (new \App\Libraries\RentalService())->run($action, $args);
            if (in_array($action, ['cancel','staff_cancel'], true)) {
                // The rental cancellation has committed. A provider outage must not undo it.
                try {
                    $pending = db_connect()->table('payments')->where(['active_rental'=>$args[0],'status'=>'pending'])->get()->getRowArray();
                    if ($pending && ($pending['session_id'] || $pending['provider']==='simulated')) (new \App\Libraries\PaymentService())->sync($pending['id'], true);
                } catch (\Throwable $e) {
                    log_message('error','Cancelled booking {id} requires payment reconciliation.',['id'=>$args[0]]);
                }
            }
            if ($action === 'book') {
                $cart = session('cart') ?? [];
                foreach ($args[3] as $line) {
                    $id = $line['equipment_id'];
                    unset($cart[$id]);
                }
                session()->set('cart', $cart);
                $url = '/bookings/'.$result.'/pay';
            }
        } catch (\DomainException $error) {
            $message = $error->getMessage();
            if ($action === 'adjust' || $action === 'staff_cancel') {
                return $this->fieldError($url, $action === 'adjust' ? 'quantity' : 'reason', $message);
            }
            if ($action === 'inspect') session()->setFlashdata('inspection', $args[2]);
            if (in_array($action, ['collect', 'inspect'], true)) {
                return redirect()->to(base_url(ltrim($url, '/')))->with('error', $message);
            }
        } catch (\Throwable $error) {
            log_message('error', 'Rental operation failed during {action}', ['action'=>$action]);
            $message = $action === 'book'
                ? 'Could not confirm the result. Check My bookings before trying again.'
                : 'Could not confirm the change. Check the current record before retrying.';
            if (in_array($action, ['collect', 'inspect', 'staff_cancel'], true)) {
                return redirect()->to(base_url(ltrim($url, '/')))->with('error', $message);
            }
        }
        return $this->done($url, $message);
    }
    protected function pdf($title, $columns, $rows, $summary, $total = null)
    {
        $pdf = new Dompdf(['isRemoteEnabled'=>false, 'isPhpEnabled'=>false, 'tempDir'=>WRITEPATH.'pdf', 'fontCache'=>WRITEPATH.'pdf']);
        $pdf->loadHtml(view('includes/pdf', compact('title', 'columns', 'rows', 'summary', 'total')));
        $pdf->setPaper('A4', count($columns) > 6 ? 'landscape' : 'portrait');
        $pdf->render();
        $pdf->getCanvas()->page_text(36, 22, 'PeakGear Rent   |   {PAGE_NUM} / {PAGE_COUNT}', null, 9);
        return $this->response->download(preg_replace('/[^A-Za-z0-9-]/', '-', $title).'.pdf', $pdf->output())->setHeader('Cache-Control','private, no-store');
    }
}
