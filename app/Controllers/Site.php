<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use Dompdf\Dompdf;

abstract class Site extends BaseController
{
    protected function page($title, $template, $data = [])
    {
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
        session()->setFlashdata('errors', $this->validator->getErrors());
        return $this->done($url, implode(' ', $this->validator->getErrors()));
    }
    protected function changeRental($action, array $args, $url, $message)
    {
        try {
            $result = (new \App\Libraries\RentalService())->run($action, $args);
            if ($action === 'book') {
                session()->remove('cart');
                $url = '/bookings/'.$result.'/confirmed';
            }
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        } catch (\Throwable $error) {
            log_message('error', 'Rental operation failed: {message}', ['message' => $error->getMessage()]);
            $message = 'Could not save this change. Please retry.';
        }
        return $this->done($url, $message);
    }
    protected function pdf($title, $columns, $rows, $summary)
    {
        $pdf = new Dompdf();
        $pdf->loadHtml(view('includes/pdf', compact('title', 'columns', 'rows', 'summary')));
        $pdf->setPaper('A4', count($columns) > 6 ? 'landscape' : 'portrait');
        $pdf->render();
        $pdf->getCanvas()->page_text(36, 22, 'PeakGear Rent   |   {PAGE_NUM} / {PAGE_COUNT}', null, 9);
        return $this->response->download(preg_replace('/[^A-Za-z0-9-]/', '-', $title).'.pdf', $pdf->output());
    }
}
