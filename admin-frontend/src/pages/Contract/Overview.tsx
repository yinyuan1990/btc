import { Card, Row, Col, Statistic, Alert, Spin, Tag, Button, Modal, InputNumber, Input, message, Divider, Descriptions, Space } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import {
  getContractOverview,
  getContractConfigOverview,
  batchSettleFees,
  setDefaultFeeRate,
  setMerchantFeeRate,
  getMerchantOnChain,
  getOrderOnChain,
} from '@/api/contract';

export default function ContractOverview() {
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['contract-overview'],
    queryFn: getContractOverview,
    refetchInterval: 30000,
  });

  const { data: chainData, isLoading: chainLoading } = useQuery({
    queryKey: ['contract-config-overview'],
    queryFn: getContractConfigOverview,
    refetchInterval: 30000,
  });

  const [feeRate, setFeeRate] = useState<number>(100);
  const [merchantAddr, setMerchantAddr] = useState('');
  const [merchantRate, setMerchantRate] = useState<number>(100);
  const [queryMerchantAddr, setQueryMerchantAddr] = useState('');
  const [merchantInfo, setMerchantInfo] = useState<any>(null);
  const [queryOrderId, setQueryOrderId] = useState<number | null>(null);
  const [orderInfo, setOrderInfo] = useState<any>(null);

  const settleMutation = useMutation({
    mutationFn: batchSettleFees,
    onSuccess: (res: any) => {
      if (res?.code === 0) {
        message.success('批量结算成功！交易哈希：' + (res.data?.txHash || '').slice(0, 16) + '...');
        queryClient.invalidateQueries({ queryKey: ['contract-config-overview'] });
      } else {
        message.error('结算失败：' + (res?.message || '未知错误'));
      }
    },
    onError: (err: any) => message.error('请求失败：' + err.message),
  });

  const defaultFeeMutation = useMutation({
    mutationFn: (rate: number) => setDefaultFeeRate(rate),
    onSuccess: (res: any) => {
      if (res?.code === 0) {
        message.success('默认费率已更新！');
        queryClient.invalidateQueries({ queryKey: ['contract-config-overview'] });
      } else {
        message.error('设置失败：' + (res?.message || '未知错误'));
      }
    },
    onError: (err: any) => message.error('请求失败：' + err.message),
  });

  const merchantFeeMutation = useMutation({
    mutationFn: ({ addr, rate }: { addr: string; rate: number }) => setMerchantFeeRate(addr, rate),
    onSuccess: (res: any) => {
      if (res?.code === 0) {
        message.success('商户费率已更新！');
      } else {
        message.error('设置失败：' + (res?.message || '未知错误'));
      }
    },
    onError: (err: any) => message.error('请求失败：' + err.message),
  });

  const handleSettle = () => {
    Modal.confirm({
      title: '确认手动结算',
      content: '将立即把当前累积的所有手续费按比例分发给四方（平台/渠道/商务/外汇），确认执行？',
      okText: '立即结算',
      okType: 'primary',
      cancelText: '取消',
      onOk: () => settleMutation.mutate(),
    });
  };

  const handleQueryMerchant = async () => {
    if (!queryMerchantAddr) { message.warning('请输入商户地址'); return; }
    try {
      const res: any = await getMerchantOnChain(queryMerchantAddr);
      setMerchantInfo(res?.code === 0 ? res.data : null);
      if (res?.code !== 0) message.error(res?.message || '查询失败');
    } catch (e: any) { message.error(e.message); }
  };

  const handleQueryOrder = async () => {
    if (!queryOrderId) { message.warning('请输入订单ID'); return; }
    try {
      const res: any = await getOrderOnChain(queryOrderId);
      setOrderInfo(res?.code === 0 ? res.data : null);
      if (res?.code !== 0) message.error(res?.message || '查询失败');
    } catch (e: any) { message.error(e.message); }
  };

  const sunToUsdt = (sun: any) => {
    const n = Number(sun);
    if (!n) return '0';
    return (n / 1000000).toFixed(2);
  };

  const sunToTrx = (sun: any) => {
    const n = Number(sun);
    if (!n) return '0';
    return (n / 1000000).toFixed(2);
  };

  const orderStatusMap: Record<number, string> = {
    0: '不存在', 1: '锁定中', 2: '已释放', 3: '已取消', 4: '仲裁中', 5: '已冻结',
  };

  if (isLoading && chainLoading) {
    return <div style={{ textAlign: 'center', padding: 50 }}><Spin size="large" /></div>;
  }

  const contract = data?.data;
  const chain = chainData?.data;

  return (
    <div>
      {/* 原有合约概览 */}
      <Card title="合约概览" style={{ marginBottom: 16 }}>
        <Row gutter={16}>
          <Col span={12}>
            <p><strong>合约地址：</strong>{contract?.contract_address || chain?.escrow_address}</p>
            <p>
              <strong>合约状态：</strong>
              <Tag color={contract?.status === 'normal' ? 'success' : 'success'}>
                {contract?.status === 'normal' ? '正常' : '运行中'}
              </Tag>
            </p>
          </Col>
          <Col span={12}>
            <p><strong>链类型：</strong><Tag color="blue">{chain?.chain || 'TRON'}</Tag></p>
            <p><strong>平台地址：</strong>{chain?.platform_address || '-'}</p>
          </Col>
        </Row>
      </Card>

      {/* 链上实时数据 */}
      <Card
        title="链上实时数据"
        style={{ marginBottom: 16 }}
        extra={<Tag color="green">每30秒自动刷新</Tag>}
      >
        <Divider orientation="left" plain>合约地址余额</Divider>
        <Row gutter={16} style={{ marginBottom: 16 }}>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="合约 USDT 余额"
              value={sunToUsdt(chain?.contract_balance)}
              suffix="USDT"
              valueStyle={{ color: '#3f8600' }}
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="待结算手续费"
              value={sunToUsdt(chain?.pending_fees)}
              suffix="USDT"
              valueStyle={{ color: '#cf1322', fontWeight: 700 }}
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="合约 TRX (Gas)"
              value={sunToTrx(chain?.contract_trx)}
              suffix="TRX"
              valueStyle={{ color: '#1890ff' }}
            />
          </Col>
        </Row>
        <Divider orientation="left" plain>平台钱包余额</Divider>
        <Row gutter={16}>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="平台 USDT 余额"
              value={sunToTrx(chain?.platform_usdt)}
              suffix="USDT"
              valueStyle={{ color: '#3f8600' }}
            />
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Statistic
              title="平台 TRX (Gas)"
              value={sunToTrx(chain?.platform_trx)}
              suffix="TRX"
              valueStyle={{ color: '#1890ff' }}
            />
          </Col>
        </Row>
      </Card>

      {/* 手动结算 */}
      <Card
        title={<span>手续费批量结算 <Tag color="red">重要</Tag></span>}
        style={{ marginBottom: 16 }}
      >
        <Alert
          message="手续费结算说明"
          description="每笔订单的手续费会累积在合约的分红池中。系统每天凌晨 00:05 自动结算一次，也可以随时点下方按钮手动结算。结算后资金按比例分发给平台/渠道/商务/外汇四方。"
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
        />
        <Row align="middle" gutter={16}>
          <Col>
            <Statistic
              title="当前待结算"
              value={sunToUsdt(chain?.pending_fees)}
              suffix="USDT"
              valueStyle={{ color: '#cf1322', fontSize: 28, fontWeight: 700 }}
            />
          </Col>
          <Col>
            <Button
              type="primary"
              size="large"
              danger
              loading={settleMutation.isPending}
              onClick={handleSettle}
              style={{ height: 56, fontSize: 18, padding: '0 40px', borderRadius: 8 }}
            >
              立即结算分润
            </Button>
          </Col>
        </Row>
      </Card>

      {/* 费率配置 */}
      <Card title="手续费率配置" style={{ marginBottom: 16 }}>
        <Row gutter={24}>
          <Col xs={24} lg={12}>
            <Card type="inner" title="默认费率（全局）" size="small">
              <Space>
                <InputNumber
                  min={0}
                  max={1000}
                  value={feeRate}
                  onChange={(v) => setFeeRate(v || 0)}
                  addonAfter="基点"
                  style={{ width: 180 }}
                />
                <span style={{ color: '#999' }}>（100 = 1%）</span>
                <Button
                  type="primary"
                  loading={defaultFeeMutation.isPending}
                  onClick={() => {
                    Modal.confirm({
                      title: '确认修改默认费率',
                      content: `将默认费率设为 ${feeRate} 基点（${(feeRate / 100).toFixed(2)}%），确认？`,
                      onOk: () => defaultFeeMutation.mutate(feeRate),
                    });
                  }}
                >
                  保存
                </Button>
              </Space>
            </Card>
          </Col>
          <Col xs={24} lg={12}>
            <Card type="inner" title="单个商户费率" size="small">
              <Space direction="vertical" style={{ width: '100%' }}>
                <Input
                  placeholder="商户钱包地址（T开头）"
                  value={merchantAddr}
                  onChange={(e) => setMerchantAddr(e.target.value)}
                />
                <Space>
                  <InputNumber
                    min={0}
                    max={1000}
                    value={merchantRate}
                    onChange={(v) => setMerchantRate(v || 0)}
                    addonAfter="基点"
                    style={{ width: 180 }}
                  />
                  <Button
                    type="primary"
                    loading={merchantFeeMutation.isPending}
                    onClick={() => {
                      if (!merchantAddr) { message.warning('请输入商户地址'); return; }
                      merchantFeeMutation.mutate({ addr: merchantAddr, rate: merchantRate });
                    }}
                  >
                    设置
                  </Button>
                </Space>
              </Space>
            </Card>
          </Col>
        </Row>
      </Card>

      {/* 链上查询 */}
      <Card title="链上数据查询" style={{ marginBottom: 16 }}>
        <Row gutter={24}>
          <Col xs={24} lg={12}>
            <Card type="inner" title="查询商户链上信息" size="small">
              <Space style={{ marginBottom: 12 }}>
                <Input
                  placeholder="商户钱包地址"
                  value={queryMerchantAddr}
                  onChange={(e) => setQueryMerchantAddr(e.target.value)}
                  style={{ width: 300 }}
                />
                <Button type="primary" onClick={handleQueryMerchant}>查询</Button>
              </Space>
              {merchantInfo && (
                <Descriptions column={2} size="small" bordered>
                  <Descriptions.Item label="总保证金">{sunToUsdt(merchantInfo.total)} USDT</Descriptions.Item>
                  <Descriptions.Item label="锁定金额">{sunToUsdt(merchantInfo.locked)} USDT</Descriptions.Item>
                  <Descriptions.Item label="可用金额">{sunToUsdt(merchantInfo.available)} USDT</Descriptions.Item>
                  <Descriptions.Item label="费率">{merchantInfo.feeRate} 基点</Descriptions.Item>
                  <Descriptions.Item label="状态">
                    <Tag color={merchantInfo.isActive ? 'green' : 'default'}>
                      {merchantInfo.isActive ? '活跃' : '未激活'}
                    </Tag>
                  </Descriptions.Item>
                  <Descriptions.Item label="违规次数">{merchantInfo.violations}</Descriptions.Item>
                </Descriptions>
              )}
            </Card>
          </Col>
          <Col xs={24} lg={12}>
            <Card type="inner" title="查询链上订单" size="small">
              <Space style={{ marginBottom: 12 }}>
                <InputNumber
                  placeholder="订单ID"
                  value={queryOrderId}
                  onChange={(v) => setQueryOrderId(v)}
                  style={{ width: 200 }}
                />
                <Button type="primary" onClick={handleQueryOrder}>查询</Button>
              </Space>
              {orderInfo && (
                <Descriptions column={1} size="small" bordered>
                  <Descriptions.Item label="商户地址">{orderInfo.merchant}</Descriptions.Item>
                  <Descriptions.Item label="买家地址">{orderInfo.buyer}</Descriptions.Item>
                  <Descriptions.Item label="金额">{sunToUsdt(orderInfo.amount)} USDT</Descriptions.Item>
                  <Descriptions.Item label="费率">{orderInfo.feeRate} 基点</Descriptions.Item>
                  <Descriptions.Item label="状态">
                    <Tag color={orderInfo.status === 2 ? 'green' : orderInfo.status === 1 ? 'orange' : 'default'}>
                      {orderStatusMap[orderInfo.status] || '未知'}
                    </Tag>
                  </Descriptions.Item>
                </Descriptions>
              )}
            </Card>
          </Col>
        </Row>
      </Card>

      {/* 承兑商今日统计 */}
      <Card
        title={<span>承兑商今日统计 <Tag color="blue">保证金锁定/放币</Tag></span>}
        style={{ marginBottom: 16 }}
      >
        <Row gutter={16}>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="锁定次数" value={contract?.today_stats?.lock_count || 0} suffix="次" />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="锁定金额" value={Number(contract?.today_stats?.lock_amount || 0).toFixed(2)} suffix="USDT" />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="放币次数" value={contract?.today_stats?.release_count || 0} suffix="次"
              valueStyle={{ color: '#52c41a' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="放币金额" value={Number(contract?.today_stats?.release_amount || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ color: '#52c41a' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="今日手续费" value={Number(contract?.today_stats?.merchant_fee || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ color: '#faad14' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="承兑商总数" value={`${contract?.statistics?.active_merchants || 0} / ${contract?.statistics?.total_merchants || 0}`}
              suffix="活跃/总" />
          </Col>
        </Row>
        <Row gutter={16} style={{ marginTop: 12 }}>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="已验证保证金" value={Number(contract?.statistics?.total_deposit_verified || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ fontWeight: 700, color: '#3f8600' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="活跃总保证金(含未验证)" value={Number(contract?.statistics?.total_deposit || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ fontWeight: 600 }} />
            {(contract?.statistics?.unverified_merchant_count ?? 0) > 0 && (
              <span style={{ color: '#ff4d4f', fontSize: 12 }}>
                ⚠ {contract.statistics.unverified_merchant_count}个承兑商无链上哈希
              </span>
            )}
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="当前锁定订单" value={contract?.statistics?.locked_orders || 0} suffix="笔" />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="当前锁定金额" value={Number(contract?.statistics?.total_locked || 0).toFixed(2)} suffix="USDT" />
          </Col>
        </Row>
      </Card>

      {/* 外汇平台今日统计 */}
      <Card
        title={<span>外汇平台今日统计 <Tag color="purple">买U / 卖U / 充值</Tag></span>}
        style={{ marginBottom: 16 }}
      >
        <Divider orientation="left" plain>今日订单</Divider>
        <Row gutter={16}>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="买U订单" value={contract?.forex_today_stats?.buy_count || 0} suffix="笔"
              valueStyle={{ color: '#52c41a' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="买U金额" value={Number(contract?.forex_today_stats?.buy_amount || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ color: '#52c41a' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="卖U订单" value={contract?.forex_today_stats?.sell_count || 0} suffix="笔"
              valueStyle={{ color: '#ff4d4f' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="卖U金额" value={Number(contract?.forex_today_stats?.sell_amount || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ color: '#ff4d4f' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="完成订单" value={contract?.forex_today_stats?.completed_count || 0} suffix="笔" />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="完成金额" value={Number(contract?.forex_today_stats?.completed_amount || 0).toFixed(2)} suffix="USDT" />
          </Col>
        </Row>
        <Row gutter={16} style={{ marginTop: 8 }}>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="今日手续费" value={Number(contract?.forex_today_stats?.total_fee || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ color: '#faad14' }} />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="今日充值次数" value={contract?.forex_today_stats?.deposit_count || 0} suffix="次" />
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Statistic title="今日充值金额" value={Number(contract?.forex_today_stats?.deposit_amount || 0).toFixed(2)} suffix="USDT" />
          </Col>
        </Row>
        <Divider orientation="left" plain>外汇池总览</Divider>
        <Row gutter={16}>
          <Col xs={12} sm={8} lg={6}>
            <Statistic title="外汇平台总数" value={`${contract?.statistics?.active_forex || 0} / ${contract?.statistics?.total_forex || 0}`}
              suffix="活跃/总" />
          </Col>
          <Col xs={12} sm={8} lg={6}>
            <Statistic title="外汇池总余额" value={Number(contract?.statistics?.total_pool_balance || 0).toFixed(2)} suffix="USDT"
              valueStyle={{ fontWeight: 600, color: '#722ed1' }} />
          </Col>
          <Col xs={12} sm={8} lg={6}>
            <Statistic title="累计充入" value={Number(contract?.statistics?.total_pool_deposited || 0).toFixed(2)} suffix="USDT" />
          </Col>
        </Row>
      </Card>

      {/* 告警 */}
      {contract?.alerts && contract.alerts.length > 0 && (
        <Card title="告警信息">
          {contract.alerts.map((alert: any, index: number) => (
            <Alert
              key={index}
              message={alert.message}
              description={`时间：${alert.time}`}
              type={alert.type === 'error' ? 'error' : 'warning'}
              showIcon
              style={{ marginBottom: 8 }}
            />
          ))}
        </Card>
      )}
    </div>
  );
}
