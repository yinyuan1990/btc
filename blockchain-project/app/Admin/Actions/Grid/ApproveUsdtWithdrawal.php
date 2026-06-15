<?php

namespace App\Admin\Actions\Grid;

use Dcat\Admin\Actions\Response;
use Dcat\Admin\Grid\RowAction;
use Dcat\Admin\Traits\HasPermissions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ApproveUsdtWithdrawal extends RowAction
{
    protected $title = '审核通过';

    public function handle(Request $request)
    {
        $id = $this->getKey();
        
        try {
            $service = app(\App\Services\WithdrawalService::class);
            $result = $service->approveUsdtWithdrawal($id, admin()->user()->id);
            
            return $this->response()
                ->success('审核通过，链上转账成功')
                ->refresh();
        } catch (\Exception $e) {
            return $this->response()
                ->error('操作失败：' . $e->getMessage());
        }
    }

    public function confirm()
    {
        return ['确认审核通过该提币申请？', '审核通过后将立即执行链上转账'];
    }

    public function display()
    {
        if ($this->row->status === 'pending') {
            return parent::display();
        }
        return '';
    }
}
