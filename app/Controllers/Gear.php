<?php

namespace App\Controllers;

class Gear extends Site
{
    public const TYPES = ['stock_in','stock_out','company_hold','company_release','damaged','repaired'];
    public function listing()
    {
        $q = \App\Libraries\Reports::query('inventory_report');
        foreach (['category' => 'category','status' => 'equipment_status'] as $key => $column) {
            if ($value = queryValue($key)) {
                $q->where($column, $value);
            }
        }
        if ($search = queryValue('q')) {
            $q->groupStart()->like('equipment_name', $search)->orLike('item_code', $search)->groupEnd();
        }
        return $this->page('Equipment', 'management/equipment', ['rows' => $q->orderBy('equipment_name')->get()->getResultArray()]);
    }
    public function form($id = null)
    {
        $item = $id ? $this->record('equipment_items', $id) : [];
        $history = $id ? \App\Libraries\Reports::query('stock_adjustment_report')->where('item_code', $item['item_code'])->orderBy('id', 'DESC')->get()->getResultArray() : [];
        return $this->page($id ? $item['name'] : 'Add equipment', 'management/edit_equipment', compact('item', 'history'));
    }
    public function save($id = null)
    {
        $url = '/management/equipment/'.($id ?? 'new');
        $rules = ['name' => 'required|min_length[2]|max_length[150]','description' => 'permit_empty|max_length[4000]','category' => 'required|in_list['.implode(',', Shop::CATEGORIES).']','daily_rate' => 'required|regex_match[/^[0-9]{1,8}(\.[0-9]{1,2})?$/]|greater_than[0]'];
        if (!$id) {
            $rules['total_stock'] = 'required|is_natural|less_than[1000000000]';
        }
        $photo = $this->request->getFile('photo');
        $upload = $photo && $photo->getError() !== UPLOAD_ERR_NO_FILE;
        if ($upload) {
            $rules['photo'] = 'uploaded[photo]|is_image[photo]|mime_in[photo,image/jpeg,image/png,image/webp]|max_size[photo,4096]|max_dims[photo,6000,6000]';
        }
        if (!$this->validateData($this->request->getPost(), $rules)) {
            return $this->invalid($url);
        }
        $row = $this->request->getPost(['name','description','category','daily_rate']);
        if (mb_strlen(trim($this->request->getPost('name'))) < 2) {
            return $this->done($url, 'Enter a name of at least two characters.');
        }
        $row['is_active'] = $this->request->getPost('active') === '1' ? 1 : 0;
        $old = $id ? $this->record('equipment_items', $id) : [];
        if (!$id) {
            $row['item_code'] = 'PGR-'.strtoupper(bin2hex(random_bytes(5)));
            $row['total_stock'] = $this->request->getPost('total_stock');
        }
        if ($upload) {
            $ext = ['image/jpeg' => 'jpg','image/png' => 'png','image/webp' => 'webp'][$photo->getMimeType()];
            $file = bin2hex(random_bytes(16)).'.'.$ext;
            $photo->move(FCPATH.'uploads/equipment', $file);
            $row['image'] = 'uploads/equipment/'.$file;
        }
        $q = db_connect()->table('equipment_items');
        try {
            $ok = $id ? $q->where('id', $id)->update($row) : $q->insert($row);
            if (!$ok) {
                throw new \RuntimeException();
            }
        } catch (\Throwable $e) {
            if ($upload) {
                unlink(FCPATH.$row['image']);
            }return $this->done($url, 'Could not save equipment. Check the details.');
        }
        if ($upload) {
            $this->cleanup($old['image'] ?? null);
        }
        return $this->done('/management/equipment', 'Equipment saved.');
    }
    private function cleanup($path)
    {
        if ($path && preg_match('~^uploads/equipment/[a-f0-9]{32}\.(jpg|png|webp)$~D', $path) && !db_connect()->table('equipment_items')->where('image', $path)->countAllResults() && is_file(FCPATH.$path)) {
            unlink(FCPATH.$path);
        }
    }
    public function remove($id)
    {
        $item = $this->record('equipment_items', $id);
        $q = db_connect()->table('equipment_items');
        foreach (['rental_items','stock_adjustments'] as $table) {
            if (db_connect()->table($table)->where('equipment_id', $id)->countAllResults()) {
                $q->where('id', $id)->update(['is_active' => 0]);
                return $this->done('/management/equipment', 'Historical records retained. Equipment deactivated.');
            }
        }
        try {
            if (!$q->where('id', $id)->delete()) {
                return $this->done('/management/equipment', 'Equipment could not be removed.');
            }
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            return $this->done('/management/equipment', 'This equipment is in use. Open its details to deactivate it.');
        }
        $this->cleanup($item['image']);
        return $this->done('/management/equipment', 'Equipment removed.');
    }
    public function adjust($id)
    {
        $url = '/management/equipment/'.$id;
        if (!$this->validateData($this->request->getPost(), ['type' => 'required|in_list['.implode(',', self::TYPES).']','quantity' => 'required|is_natural_no_zero|less_than[1000000000]','reason' => 'required|max_length[1000]'])) {
            return $this->invalid($url);
        }
        return $this->changeRental('adjust', [$id,session('uid'),$this->request->getPost('type'),$this->request->getPost('quantity'),$this->request->getPost('reason')], $url, 'Stock adjusted.');
    }
}
