<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OtcMerchant;
use App\Models\ForexPlatform;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AssetAuditController extends Controller
{
    /**
     * 资金验证总览：链上余额 vs DB 期望值
     */
    public function verify(): JsonResponse
    {
        try {
            $bc = BlockchainServiceFactory::create();
            $platformAddr = config('blockchain.tron.platform_address');
            $escrowAddr   = config('blockchain.tron.escrow_address');

            // ===== 1. 链上实时余额 =====
            $contractUsdtOnChain = $this->sunToUsdt($bc->getContractBalance());
            $platformUsdtOnChain = $this->sunToUsdt($bc->getUSDTBalance($platformAddr));
            $platformTrxOnChain  = $this->sunToTrx($bc->getTRXBalance($platformAddr));
            $pendingFeesOnChain  = $this->sunToUsdt($bc->getPendingFees());

            // ===== 2. DB 期望值 =====

            // 承兑商活跃保证金总额（DB记账）
            $dbMerchantDeposit = (float) OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)
                ->sum('deposit_amount');

            // 承兑商锁定中的订单金额（买单=消耗保证金）
            $dbMerchantLocked = (float) EscrowOrder::where('order_type', EscrowOrder::TYPE_BUY)
                ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                ->sum('usdt_amount');

            // 外汇平台池余额总和（DB记账）
            $dbForexPoolTotal = (float) ForexPlatform::where('status', 1)->sum('pool_balance');

            // 外汇平台锁定中的卖单金额
            $dbForexLocked = (float) EscrowOrder::where('order_type', EscrowOrder::TYPE_SELL)
                ->whereNotNull('forex_platform_id')
                ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                ->sum('usdt_amount');

            // 已完成订单 — 各方向流出
            $completedBuyUsdt = (float) EscrowOrder::where('order_type', EscrowOrder::TYPE_BUY)
                ->where('status', EscrowOrder::STATUS_COMPLETED)
                ->sum('usdt_amount');
            $completedSellUsdt = (float) EscrowOrder::where('order_type', EscrowOrder::TYPE_SELL)
                ->where('status', EscrowOrder::STATUS_COMPLETED)
                ->sum('usdt_amount');
            $totalFeeCollected = (float) EscrowOrder::where('status', EscrowOrder::STATUS_COMPLETED)
                ->sum('fee');

            // ===== 3. 每个外汇平台对比 =====
            $forexPlatforms = ForexPlatform::where('status', 1)->get();
            $forexDetails = [];
            $forexWalletUsdtTotal = 0;
            foreach ($forexPlatforms as $fp) {
                $onChainPool = '0';
                $onChainWallet = '0';
                try {
                    if ($fp->tron_address) {
                        $onChainPool = $this->sunToUsdt($bc->getUSDTBalance($fp->tron_address));
                    }
                    if ($fp->wallet_address && $fp->wallet_address !== $fp->tron_address) {
                        $onChainWallet = $this->sunToUsdt($bc->getUSDTBalance($fp->wallet_address));
                    }
                } catch (\Exception $e) {
                    Log::warning("AssetAudit: 获取外汇平台 {$fp->id} 链上余额失败", ['error' => $e->getMessage()]);
                }
                $forexWalletUsdtTotal += (float) $onChainWallet;

                $lockedSell = (float) EscrowOrder::where('forex_platform_id', $fp->id)
                    ->where('order_type', EscrowOrder::TYPE_SELL)
                    ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                    ->sum('usdt_amount');

                $completedBuy = (float) EscrowOrder::where('forex_platform_id', $fp->id)
                    ->where('order_type', EscrowOrder::TYPE_BUY)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('usdt_amount');
                $completedSell = (float) EscrowOrder::where('forex_platform_id', $fp->id)
                    ->where('order_type', EscrowOrder::TYPE_SELL)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('usdt_amount');
                $feeSum = (float) EscrowOrder::where('forex_platform_id', $fp->id)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('fee');

                $forexDetails[] = [
                    'id'                => $fp->id,
                    'name'              => $fp->name,
                    'tron_address'      => $fp->tron_address,
                    'wallet_address'    => $fp->wallet_address,
                    'db_pool_balance'   => (float) $fp->pool_balance,
                    'db_total_deposited'=> (float) $fp->total_deposited,
                    'onchain_pool_usdt' => (float) $onChainPool,
                    'onchain_wallet_usdt'=> (float) $onChainWallet,
                    'locked_sell_amount'=> $lockedSell,
                    'completed_buy'     => $completedBuy,
                    'completed_sell'    => $completedSell,
                    'total_fee'         => $feeSum,
                ];
            }

            // ===== 4. 每个活跃承兑商对比 =====
            $merchants = OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)->get();
            $merchantDetails = [];
            foreach ($merchants as $m) {
                $lockedBuy = (float) EscrowOrder::where('merchant_id', $m->id)
                    ->where('order_type', EscrowOrder::TYPE_BUY)
                    ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                    ->sum('usdt_amount');

                $completedBuyM = (float) EscrowOrder::where('merchant_id', $m->id)
                    ->where('order_type', EscrowOrder::TYPE_BUY)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('usdt_amount');
                $completedSellM = (float) EscrowOrder::where('merchant_id', $m->id)
                    ->where('order_type', EscrowOrder::TYPE_SELL)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('usdt_amount');
                $feeSumM = (float) EscrowOrder::where('merchant_id', $m->id)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('fee');

                $available = bcsub((string)$m->deposit_amount, (string)$lockedBuy, 6);

                $merchantDetails[] = [
                    'id'               => $m->id,
                    'user_id'          => $m->user_id,
                    'wallet_address'   => $m->wallet_address,
                    'db_deposit'       => (float) $m->deposit_amount,
                    'locked_buy'       => $lockedBuy,
                    'available'        => max(0, (float) $available),
                    'completed_buy'    => $completedBuyM,
                    'completed_sell'   => $completedSellM,
                    'total_fee'        => $feeSumM,
                    'has_tx_hash'      => !empty($m->deposit_tx_hash),
                    'deposit_tx_hash'  => $m->deposit_tx_hash,
                ];
            }

            // ===== 5. 双层校验 =====

            // 每个外汇平台：DB记录应收 = Σ(已完成买U的 actual_amount)
            foreach ($forexDetails as &$fd) {
                $fd['db_expected_wallet'] = (float) EscrowOrder::where('forex_platform_id', $fd['id'])
                    ->where('order_type', EscrowOrder::TYPE_BUY)
                    ->where('status', EscrowOrder::STATUS_COMPLETED)
                    ->sum('actual_amount');
            }
            unset($fd);

            // 平台应收（外汇钱包应到账总额）= 所有已完成买U的 actual_amount
            $totalExpectedForexWallet = (float) EscrowOrder::where('order_type', EscrowOrder::TYPE_BUY)
                ->where('status', EscrowOrder::STATUS_COMPLETED)
                ->whereNotNull('forex_platform_id')
                ->sum('actual_amount');

            // 承兑商原始充入 = 当前保证金 + 已完成买U（已扣掉的部分）
            $merchantOriginalDeposit = 0;
            foreach ($merchantDetails as $md) {
                $merchantOriginalDeposit += $md['db_deposit'] + $md['completed_buy'];
            }

            // --- 校验层1：平台侧（我们能控制的钱） ---
            // 合约 + 平台 应有 = DB保证金 + 外汇池 + 累计手续费
            // 手续费在释放时从 usdt_amount 中扣除，留在 platform/contract，但 DB deposit 按全额扣减
            $platformControlled = $contractUsdtOnChain + $platformUsdtOnChain;
            $platformExpected = $dbMerchantDeposit + $dbForexPoolTotal + $totalFeeCollected;
            $platformDiff = $platformControlled - $platformExpected;

            // --- 校验层2：全系统（包含外汇钱包） ---
            // 合约 + 平台 + 外汇钱包 = 原始充入 + 外汇池
            $systemTotal = $platformControlled + $forexWalletUsdtTotal;
            $systemExpected = $merchantOriginalDeposit + $dbForexPoolTotal;
            $systemDiff = $systemTotal - $systemExpected;

            $alerts = [];

            // 平台侧校验
            if (abs($platformDiff) > 1) {
                if ($platformDiff < 0) {
                    $detail = '平台侧资金不足，可能原因：';
                    if (abs($systemDiff) <= 1) {
                        $detail .= '多转给了外汇收款钱包（双重转账）';
                    } else {
                        $detail .= '资金转向了未知地址，需紧急排查';
                    }
                    $alerts[] = [
                        'level' => 'error',
                        'message' => sprintf(
                            '【平台侧】合约%.2f + 平台%.2f = %.2f，DB期望(保证金%.2f + 外汇池%.2f + 手续费%.2f) = %.2f，缺少 %.2f USDT',
                            $contractUsdtOnChain, $platformUsdtOnChain, $platformControlled,
                            $dbMerchantDeposit, $dbForexPoolTotal, $totalFeeCollected,
                            $platformExpected, abs($platformDiff)
                        ),
                        'detail' => $detail,
                    ];
                } else {
                    $alerts[] = [
                        'level' => 'info',
                        'message' => sprintf(
                            '【平台侧】平台控制资金(%.2f) > DB期望(%.2f)，多出 %.2f USDT',
                            $platformControlled, $platformExpected, $platformDiff
                        ),
                        'detail' => '可能原因：有未记录的外部充入、或运营资金',
                    ];
                }
            }

            // 全系统校验
            if (abs($systemDiff) > 1) {
                if ($systemDiff < 0) {
                    $alerts[] = [
                        'level' => 'error',
                        'message' => sprintf(
                            '【全系统】合约+平台+外汇钱包(%.2f) < 原始充入+外汇池(%.2f)，资金缺口 %.2f USDT',
                            $systemTotal, $systemExpected, abs($systemDiff)
                        ),
                        'detail' => '严重：资金流向了未知地址，可能是bug导致转给了错误地址',
                    ];
                } else {
                    $alerts[] = [
                        'level' => 'info',
                        'message' => sprintf(
                            '【全系统】合约+平台+外汇钱包(%.2f) > 原始充入+外汇池(%.2f)，多出 %.2f USDT',
                            $systemTotal, $systemExpected, $systemDiff
                        ),
                        'detail' => '外汇钱包有外部充入或平台运营资金',
                    ];
                }
            }

            // 外汇钱包实际 vs DB应收
            foreach ($forexDetails as $fd) {
                $walletDiff = $fd['onchain_wallet_usdt'] - $fd['db_expected_wallet'];
                if ($walletDiff > 1) {
                    $alerts[] = [
                        'level' => 'warning',
                        'message' => sprintf(
                            '外汇平台[%s] 收款钱包链上(%.2f) > DB应收(%.2f)，多出 %.2f USDT',
                            $fd['name'], $fd['onchain_wallet_usdt'], $fd['db_expected_wallet'], $walletDiff
                        ),
                        'detail' => '可能是双重转账导致多收，或外汇平台自行充入',
                    ];
                }
            }

            foreach ($merchantDetails as $md) {
                if ($md['locked_buy'] > $md['db_deposit']) {
                    $alerts[] = [
                        'level' => 'error',
                        'message' => sprintf(
                            '承兑商#%d 锁定金额(%.2f) > 保证金(%.2f)，超额锁定 %.2f',
                            $md['id'], $md['locked_buy'], $md['db_deposit'],
                            $md['locked_buy'] - $md['db_deposit']
                        ),
                    ];
                }
            }

            foreach ($forexDetails as $fd) {
                if ($fd['locked_sell_amount'] > $fd['db_pool_balance']) {
                    $alerts[] = [
                        'level' => 'error',
                        'message' => sprintf(
                            '外汇平台[%s] 卖单锁定(%.2f) 超过池余额(%.2f)',
                            $fd['name'], $fd['locked_sell_amount'], $fd['db_pool_balance']
                        ),
                    ];
                }
            }

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'timestamp' => now()->toDateTimeString(),
                    'onchain' => [
                        'contract_address'  => $escrowAddr,
                        'contract_usdt'     => $contractUsdtOnChain,
                        'platform_address'  => $platformAddr,
                        'platform_usdt'     => $platformUsdtOnChain,
                        'platform_trx'      => $platformTrxOnChain,
                        'pending_fees'      => (float) $pendingFeesOnChain,
                        'forex_wallet_usdt' => $forexWalletUsdtTotal,
                    ],
                    'check' => [
                        'platform_controlled'     => $platformControlled,
                        'platform_expected'       => $platformExpected,
                        'platform_diff'           => round($platformDiff, 2),
                        'system_total'            => $systemTotal,
                        'system_expected'         => $systemExpected,
                        'system_diff'             => round($systemDiff, 2),
                        'forex_wallet_expected'   => $totalExpectedForexWallet,
                        'forex_wallet_actual'     => $forexWalletUsdtTotal,
                        'forex_wallet_diff'       => round($forexWalletUsdtTotal - $totalExpectedForexWallet, 2),
                    ],
                    'db_expected' => [
                        'merchant_deposit_total'  => $dbMerchantDeposit,
                        'merchant_original_total' => $merchantOriginalDeposit,
                        'merchant_locked_total'   => $dbMerchantLocked,
                        'forex_pool_total'        => $dbForexPoolTotal,
                        'forex_locked_total'      => $dbForexLocked,
                        'completed_buy_usdt'      => $completedBuyUsdt,
                        'completed_sell_usdt'     => $completedSellUsdt,
                        'total_fee_collected'     => $totalFeeCollected,
                    ],
                    'merchants' => $merchantDetails,
                    'forex_platforms' => $forexDetails,
                    'alerts' => $alerts,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('AssetAudit verify 失败', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json(['code' => 500, 'message' => '验证失败: ' . $e->getMessage()]);
        }
    }

    private function sunToUsdt($sun): float
    {
        $n = (float) $sun;
        return $n ? round($n / 1000000, 2) : 0;
    }

    private function sunToTrx($sun): float
    {
        $n = (float) $sun;
        return $n ? round($n / 1000000, 2) : 0;
    }
}
