<?php

namespace App\Admin\Actions\Grid;

use Dcat\Admin\Actions\Response;
use Dcat\Admin\Grid\RowAction;
use Illuminate\Http\Request;

class ApproveCnyWithdrawal extends RowAction
{
    protected $title = '审核通过';

    public function handle(Request $request)
    {
        $id = $this->getKey();
        
        try {
            $service = app(\App\Services\WithdrawalService::class);
            $service->approveCnyWithdrawal($id, admin()->user()->id);
            
            return $this->response()
                ->success('审核通过，请尽快打款')
                ->refresh();
        } catch (\Exception $e) {
            return $this->response()
                ->error('操作失败：' . $e->getMessage());
        }
    }

    public function confirm()
    {
        return ['确认审核通过该提现申请？', '审核通过后请尽快完成打款'];
    }

    public function display()
    {
        if ($this->row->status === 'pending') {
            return parent::display();
        }
        return '';
    }
}
