<?php

namespace App\Admin\Controllers;

use App\Models\UsdtWithdrawal;
use App\Models\CnyWithdrawal;
use App\Services\WithdrawalService;
use Dcat\Admin\Controllers\AdminController;
use Dcat\Admin\Grid;
use Dcat\Admin\Show;
use Dcat\Admin\Form;
use Dcat\Admin\Layout\Content;
use Illuminate\Http\Request;

class WithdrawalAuditController extends AdminController
{
    protected $withdrawalService;

    public function __construct(WithdrawalService $withdrawalService)
    {
        $this->withdrawalService = $withdrawalService;
    }

    /**
     * USDT 提币审核列表
     */
    public function usdtIndex(Content $content)
    {
        return $content
            ->title('USDT 提币审核')
            ->description('审核用户提币申请')
            ->body($this->usdtGrid());
    }

    protected function usdtGrid()
    {
        return Grid::make(UsdtWithdrawal::with(['user']), function (Grid $grid) {
            $grid->column('id', '提币ID')->sortable();
            $grid->column('user.id', '用户ID');
            $grid->column('user.name', '用户姓名');
            $grid->column('masked_address', '提币地址');
            $grid->column('amount', '提币数量')->display(function ($amount) {
                return $amount . ' USDT';
            });
            $grid->column('gas_fee', 'Gas费')->display(function ($gasFee) {
                return $gasFee . ' USDT';
            });
            $grid->column('total_amount', '总扣减')->display(function ($total) {
                return $total . ' USDT';
            });
            $grid->column('status', '状态')->using([
                'pending' => '待审核',
                'processing' => '处理中',
                'completed' => '已完成',
                'rejected' => '已拒绝',
                'failed' => '转账失败',
            ])->label([
                'pending' => 'warning',
                'processing' => 'info',
                'completed' => 'success',
                'rejected' => 'danger',
                'failed' => 'danger',
            ]);
            $grid->column('created_at', '申请时间')->sortable();
            
            $grid->actions(function (Grid\Displayers\Actions $actions) {
                $actions->append(new \App\Admin\Actions\Grid\ApproveUsdtWithdrawal());
                $actions->append(new \App\Admin\Actions\Grid\RejectUsdtWithdrawal());
            });

            $grid->filter(function (Grid\Filter $filter) {
                $filter->equal('status')->select([
                    'pending' => '待审核',
                    'processing' => '处理中',
                    'completed' => '已完成',
                    'rejected' => '已拒绝',
                    'failed' => '转账失败',
                ]);
                $filter->between('created_at')->datetime();
            });

            $grid->disableCreateButton();
            $grid->disableEditButton();
            $grid->disableDeleteButton();
        });
    }

    /**
     * CNY 提现审核列表
     */
    public function cnyIndex(Content $content)
    {
        return $content
            ->title('CNY 提现审核')
            ->description('审核承兑商提现申请')
            ->body($this->cnyGrid());
    }

    protected function cnyGrid()
    {
        return Grid::make(CnyWithdrawal::with(['merchant']), function (Grid $grid) {
            $grid->column('id', '提现ID')->sortable();
            $grid->column('merchant.id', '承兑商ID');
            $grid->column('merchant.name', '承兑商姓名');
            $grid->column('account_number_masked', '收款账户');
            $grid->column('payment_method_text', '收款方式');
            $grid->column('amount', '提现金额')->display(function ($amount) {
                return '¥' . number_format($amount, 2);
            });
            $grid->column('fee', '手续费')->display(function ($fee) {
                return '¥' . number_format($fee, 2);
            });
            $grid->column('actual_amount', '到账金额')->display(function ($actual) {
                return '¥' . number_format($actual, 2);
            });
            $grid->column('status', '状态')->using([
                'pending' => '待审核',
                'processing' => '处理中',
                'completed' => '已完成',
                'rejected' => '已拒绝',
                'failed' => '打款失败',
            ])->label([
                'pending' => 'warning',
                'processing' => 'info',
                'completed' => 'success',
                'rejected' => 'danger',
                'failed' => 'danger',
            ]);
            $grid->column('created_at', '申请时间')->sortable();
            
            $grid->actions(function (Grid\Displayers\Actions $actions) {
                $actions->append(new \App\Admin\Actions\Grid\ApproveCnyWithdrawal());
                $actions->append(new \App\Admin\Actions\Grid\CompleteCnyWithdrawal());
                $actions->append(new \App\Admin\Actions\Grid\RejectCnyWithdrawal());
            });

            $grid->filter(function (Grid\Filter $filter) {
                $filter->equal('status')->select([
                    'pending' => '待审核',
                    'processing' => '处理中',
                    'completed' => '已完成',
                    'rejected' => '已拒绝',
                    'failed' => '打款失败',
                ]);
                $filter->between('created_at')->datetime();
            });

            $grid->disableCreateButton();
            $grid->disableEditButton();
            $grid->disableDeleteButton();
        });
    }

    /**
     * USDT 提币详情
     */
    public function usdtShow($id, Content $content)
    {
        return $content
            ->title('提币详情')
            ->body(Show::make($id, UsdtWithdrawal::with(['user', 'approver']), function (Show $show) {
                $show->field('id', '提币ID');
                $show->field('user.name', '用户姓名');
                $show->field('user.phone', '手机号');
                $show->field('user.id_card', '身份证号');
                $show->field('address', '提币地址');
                $show->field('amount', '提币数量');
                $show->field('gas_fee', 'Gas费');
                $show->field('total_amount', '总扣减金额');
                $show->field('status_text', '状态');
                $show->field('tx_hash', '交易哈希')->link();
                $show->field('reject_reason', '拒绝原因');
                $show->field('fail_reason', '失败原因');
                $show->field('approver.name', '审核人');
                $show->field('approved_at', '审核时间');
                $show->field('completed_at', '完成时间');
                $show->field('created_at', '申请时间');
            }));
    }

    /**
     * CNY 提现详情
     */
    public function cnyShow($id, Content $content)
    {
        return $content
            ->title('提现详情')
            ->body(Show::make($id, CnyWithdrawal::with(['merchant', 'approver']), function (Show $show) {
                $show->field('id', '提现ID');
                $show->field('merchant.name', '承兑商姓名');
                $show->field('merchant.phone', '手机号');
                $show->field('merchant.id_card', '身份证号');
                $show->field('payment_method_text', '收款方式');
                $show->field('account_name', '账户名称');
                $show->field('account_number_masked', '账号（脱敏）');
                $show->field('amount', '提现金额');
                $show->field('fee', '手续费');
                $show->field('actual_amount', '到账金额');
                $show->field('status_text', '状态');
                $show->field('reject_reason', '拒绝原因');
                $show->field('fail_reason', '失败原因');
                $show->field('payment_voucher', '打款凭证')->image();
                $show->field('approver.name', '审核人');
                $show->field('approved_at', '审核时间');
                $show->field('completed_at', '到账时间');
                $show->field('created_at', '申请时间');
            }));
    }

    /**
     * 审核通过 USDT 提币
     */
    public function approveUsdt(Request $request)
    {
        try {
            $result = $this->withdrawalService->approveUsdtWithdrawal(
                $request->id,
                admin()->user()->id
            );

            return response()->json([
                'status' => true,
                'message' => '审核通过，链上转账成功',
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 拒绝 USDT 提币
     */
    public function rejectUsdt(Request $request)
    {
        try {
            $this->withdrawalService->rejectUsdtWithdrawal(
                $request->id,
                $request->reason,
                admin()->user()->id
            );

            return response()->json([
                'status' => true,
                'message' => '已拒绝提币申请',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 审核通过 CNY 提现
     */
    public function approveCny(Request $request)
    {
        try {
            $this->withdrawalService->approveCnyWithdrawal(
                $request->id,
                admin()->user()->id
            );

            return response()->json([
                'status' => true,
                'message' => '审核通过，请尽快打款',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 完成 CNY 提现
     */
    public function completeCny(Request $request)
    {
        try {
            $this->withdrawalService->completeCnyWithdrawal(
                $request->id,
                $request->payment_voucher
            );

            return response()->json([
                'status' => true,
                'message' => '提现已完成',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 拒绝 CNY 提现
     */
    public function rejectCny(Request $request)
    {
        try {
            $this->withdrawalService->rejectCnyWithdrawal(
                $request->id,
                $request->reason,
                admin()->user()->id
            );

            return response()->json([
                'status' => true,
                'message' => '已拒绝提现申请',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
