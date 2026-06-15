<?php

namespace App\Admin\Actions\Grid;

use Dcat\Admin\Actions\Response;
use Dcat\Admin\Grid\RowAction;
use Dcat\Admin\Widgets\Modal;
use Illuminate\Http\Request;

class RejectUsdtWithdrawal extends RowAction
{
    protected $title = '拒绝';

    public function render()
    {
        if ($this->row->status !== 'pending') {
            return '';
        }

        $modal = Modal::make()
            ->lg()
            ->title('拒绝提币申请')
            ->body(view('admin.withdrawal.reject-form', ['id' => $this->getKey()]))
            ->button($this->title);

        return $modal->render();
    }

    public function handle(Request $request)
    {
        $id = $this->getKey();
        $reason = $request->input('reason');
        
        if (empty($reason)) {
            return $this->response()->error('请填写拒绝原因');
        }
        
        try {
            $service = app(\App\Services\WithdrawalService::class);
            $service->rejectUsdtWithdrawal($id, $reason, admin()->user()->id);
            
            return $this->response()
                ->success('已拒绝提币申请')
                ->refresh();
        } catch (\Exception $e) {
            return $this->response()
                ->error('操作失败：' . $e->getMessage());
        }
    }
}
