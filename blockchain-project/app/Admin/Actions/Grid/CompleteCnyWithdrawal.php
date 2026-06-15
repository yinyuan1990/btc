<?php

namespace App\Admin\Actions\Grid;

use Dcat\Admin\Actions\Response;
use Dcat\Admin\Grid\RowAction;
use Dcat\Admin\Widgets\Modal;
use Illuminate\Http\Request;

class CompleteCnyWithdrawal extends RowAction
{
    protected $title = '确认打款完成';

    public function render()
    {
        if ($this->row->status !== 'processing') {
            return '';
        }

        $modal = Modal::make()
            ->lg()
            ->title('确认打款完成')
            ->body(view('admin.withdrawal.complete-form', ['id' => $this->getKey()]))
            ->button($this->title);

        return $modal->render();
    }

    public function handle(Request $request)
    {
        $id = $this->getKey();
        $paymentVoucher = $request->input('payment_voucher');
        
        try {
            $service = app(\App\Services\WithdrawalService::class);
            $service->completeCnyWithdrawal($id, $paymentVoucher);
            
            return $this->response()
                ->success('提现已完成')
                ->refresh();
        } catch (\Exception $e) {
            return $this->response()
                ->error('操作失败：' . $e->getMessage());
        }
    }
}
