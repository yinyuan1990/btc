import { useState, useMemo, useEffect } from 'react';
import { Card, Form, InputNumber, Button, message, Statistic, Row, Col, DatePicker, Table, Modal, Input, Select, Space, Switch, Tag, Alert, Divider, Radio } from 'antd';
import { ReloadOutlined, HistoryOutlined, PlusOutlined, SyncOutlined, ThunderboltOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';
import {
  getCurrentRateConfig,
  saveRateConfig,
  refreshRateCache,
  getRateConfigHistory,
  getMerchantRates,
  saveMerchantRate,
  deleteMerchantRate,
  saveAutoRateSetting,
  fetchAutoRate,
} from '@/api/rateConfig';
import dayjs from 'dayjs';

function ProfitPreview({ baseRate, buyFloat, sellFloat, label }: {
  baseRate: number;
  buyFloat: number;
  sellFloat: number;
  label: string;
}) {
  if (!baseRate || baseRate <= 0) return null;

  const buyRate = baseRate * (1 + buyFloat / 100);
  const sellRate = baseRate * (1 - sellFloat / 100);
  const buyProfit = buyRate - baseRate;
  const sellProfit = baseRate - sellRate;

  return (
    <div style={{ background: '#fafafa', borderRadius: 8, padding: '12px 16px', marginBottom: 12 }}>
      <div style={{ fontWeight: 600, marginBottom: 8 }}>{label} 利润预览</div>
      <Row gutter={16}>
        <Col span={8}>
          <div style={{ fontSize: 12, color: '#999' }}>买入汇率</div>
          <div style={{ fontSize: 18, fontWeight: 600, color: '#cf1322' }}>{buyRate.toFixed(4)}</div>
          <div style={{ fontSize: 12, color: buyProfit >= 0 ? '#cf1322' : '#52c41a', fontWeight: 600 }}>
            利润: +{buyProfit.toFixed(4)} / U
          </div>
        </Col>
        <Col span={8}>
          <div style={{ fontSize: 12, color: '#999' }}>卖出汇率</div>
          <div style={{ fontSize: 18, fontWeight: 600, color: '#3f8600' }}>{sellRate.toFixed(4)}</div>
          <div style={{ fontSize: 12, color: sellProfit >= 0 ? '#cf1322' : '#52c41a', fontWeight: 600 }}>
            利润: +{sellProfit.toFixed(4)} / U
          </div>
        </Col>
        <Col span={8}>
          <div style={{ fontSize: 12, color: '#999' }}>模拟 100U 交易</div>
          <div style={{ fontSize: 14 }}>
            <span>买入赚: </span>
            <span style={{ color: '#cf1322', fontWeight: 600 }}>{(buyProfit * 100).toFixed(2)} CNY</span>
          </div>
          <div style={{ fontSize: 14 }}>
            <span>卖出赚: </span>
            <span style={{ color: '#cf1322', fontWeight: 600 }}>{(sellProfit * 100).toFixed(2)} CNY</span>
          </div>
        </Col>
      </Row>
    </div>
  );
}

export default function RateConfig() {
  const [form] = Form.useForm();
  const [merchantForm] = Form.useForm();
  const queryClient = useQueryClient();
  const [historyVisible, setHistoryVisible] = useState(false);
  const [merchantModalVisible, setMerchantModalVisible] = useState(false);

  const { data: currentRate, isLoading } = useQuery({
    queryKey: ['current-rate-config'],
    queryFn: getCurrentRateConfig,
    refetchInterval: 30000,
  });

  const { data: historyData } = useQuery({
    queryKey: ['rate-config-history'],
    queryFn: () => getRateConfigHistory({ per_page: 50 }),
    enabled: historyVisible,
  });

  const { data: merchantRatesData } = useQuery({
    queryKey: ['merchant-rates'],
    queryFn: () => getMerchantRates({ per_page: 100 }),
  });

  const { data: merchantListData } = useQuery({
    queryKey: ['merchant-list-all'],
    queryFn: () => request.get('/admin/merchant/list', { params: { page: 1, per_page: 1000 } }),
  });

  // 当API数据加载后，用当前值填充表单
  useEffect(() => {
    if (currentRate?.data) {
      const r = currentRate.data;
      form.setFieldsValue({
        base_rate: r.base_rate,
        buy_float_rate: parseFloat(((r.buy_float_rate || 0) * 100).toFixed(2)),
        sell_float_rate: parseFloat(((r.sell_float_rate || 0) * 100).toFixed(2)),
        c2c_buy_float_rate: parseFloat(((r.c2c_buy_float_rate ?? r.buy_float_rate ?? 0) * 100).toFixed(2)),
        c2c_sell_float_rate: parseFloat(((r.c2c_sell_float_rate ?? r.sell_float_rate ?? 0) * 100).toFixed(2)),
      });
    }
  }, [currentRate?.data]);

  const saveMutation = useMutation({
    mutationFn: saveRateConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['current-rate-config'] });
    },
    onError: () => { message.error('保存失败'); },
  });

  const refreshMutation = useMutation({
    mutationFn: refreshRateCache,
    onSuccess: () => {
      message.success('刷新成功');
      queryClient.invalidateQueries({ queryKey: ['current-rate-config'] });
    },
  });

  const autoSettingMutation = useMutation({
    mutationFn: saveAutoRateSetting,
    onSuccess: () => {
      message.success('自动汇率设置已保存');
      queryClient.invalidateQueries({ queryKey: ['current-rate-config'] });
    },
    onError: () => { message.error('设置失败'); },
  });

  const fetchAutoMutation = useMutation({
    mutationFn: fetchAutoRate,
    onSuccess: (res: any) => {
      if (res?.data?.rate) {
        message.success(`拉取成功: ${res.data.rate}`);
      } else {
        message.warning('拉取失败，请稍后重试');
      }
      queryClient.invalidateQueries({ queryKey: ['current-rate-config'] });
    },
    onError: () => { message.error('拉取失败'); },
  });

  const saveMerchantMutation = useMutation({
    mutationFn: saveMerchantRate,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['merchant-rates'] });
      setMerchantModalVisible(false);
      merchantForm.resetFields();
    },
  });

  const deleteMerchantMutation = useMutation({
    mutationFn: deleteMerchantRate,
    onSuccess: () => {
      message.success('删除成功');
      queryClient.invalidateQueries({ queryKey: ['merchant-rates'] });
    },
  });

  const handleSave = (values: any) => {
    saveMutation.mutate({
      base_rate: values.base_rate,
      buy_float_rate: values.buy_float_rate / 100,
      sell_float_rate: values.sell_float_rate / 100,
      c2c_buy_float_rate: values.c2c_buy_float_rate / 100,
      c2c_sell_float_rate: values.c2c_sell_float_rate / 100,
      effective_at: values.effective_at ? dayjs(values.effective_at).format('YYYY-MM-DD HH:mm:ss') : undefined,
    });
  };

  const handleSaveMerchant = (values: any) => {
    saveMerchantMutation.mutate(values);
  };

  const rate = currentRate?.data;
  const autoSetting = rate?.auto_rate || { enabled: false, platform: 'okx', last_rate: null, last_fetch_at: null };

  const buyRate = rate ? (rate.base_rate * (1 + rate.buy_float_rate)).toFixed(4) : '0.00';
  const sellRate = rate ? (rate.base_rate * (1 - rate.sell_float_rate)).toFixed(4) : '0.00';
  const c2cBuyRate = rate ? (rate.base_rate * (1 + (rate.c2c_buy_float_rate ?? rate.buy_float_rate))).toFixed(4) : '0.00';
  const c2cSellRate = rate ? (rate.base_rate * (1 - (rate.c2c_sell_float_rate ?? rate.sell_float_rate))).toFixed(4) : '0.00';

  const formBaseRate = Form.useWatch('base_rate', form);
  const formBuyFloat = Form.useWatch('buy_float_rate', form);
  const formSellFloat = Form.useWatch('sell_float_rate', form);
  const formC2cBuyFloat = Form.useWatch('c2c_buy_float_rate', form);
  const formC2cSellFloat = Form.useWatch('c2c_sell_float_rate', form);

  const previewBaseRate = formBaseRate || rate?.base_rate || 0;
  const previewBuyFloat = formBuyFloat ?? ((rate?.buy_float_rate || 0) * 100);
  const previewSellFloat = formSellFloat ?? ((rate?.sell_float_rate || 0) * 100);
  const previewC2cBuyFloat = formC2cBuyFloat ?? ((rate?.c2c_buy_float_rate ?? rate?.buy_float_rate ?? 0) * 100);
  const previewC2cSellFloat = formC2cSellFloat ?? ((rate?.c2c_sell_float_rate ?? rate?.sell_float_rate ?? 0) * 100);

  const historyColumns = [
    { title: '基础汇率', dataIndex: 'base_rate', key: 'base_rate' },
    { title: '外汇买入(%)', dataIndex: 'buy_float_rate', key: 'buy_float_rate', render: (v: number) => v ? (v * 100).toFixed(2) : '-' },
    { title: '外汇卖出(%)', dataIndex: 'sell_float_rate', key: 'sell_float_rate', render: (v: number) => v ? (v * 100).toFixed(2) : '-' },
    { title: 'C2C买入(%)', dataIndex: 'c2c_buy_float_rate', key: 'c2c_buy_float_rate', render: (v: number) => v ? (v * 100).toFixed(2) : '-' },
    { title: 'C2C卖出(%)', dataIndex: 'c2c_sell_float_rate', key: 'c2c_sell_float_rate', render: (v: number) => v ? (v * 100).toFixed(2) : '-' },
    { title: '生效时间', dataIndex: 'effective_at', key: 'effective_at', render: (t: string) => dayjs(t).format('YYYY-MM-DD HH:mm') },
    { title: '创建时间', dataIndex: 'created_at', key: 'created_at', render: (t: string) => dayjs(t).format('YYYY-MM-DD HH:mm') },
  ];

  const merchantColumns = [
    { title: '承兑商ID', dataIndex: 'merchant_id', key: 'merchant_id', width: 100 },
    { title: '承兑商名称', dataIndex: 'merchant_name', key: 'merchant_name', render: (text: string, record: any) => text || record.merchant_phone || '-' },
    { title: '付款方式', dataIndex: 'payment_method', key: 'payment_method', render: (method: string) => {
      const m: Record<string, string> = { alipay: '支付宝', bank: '银行卡', wechat: '微信' };
      return method ? m[method] || method : '全部';
    }},
    { title: '买入汇率', dataIndex: 'buy_rate', key: 'buy_rate', render: (r: number) => r ? r.toFixed(4) : '使用全局' },
    { title: '卖出汇率', dataIndex: 'sell_rate', key: 'sell_rate', render: (r: number) => r ? r.toFixed(4) : '使用全局' },
    { title: '操作', key: 'action', width: 100, render: (_: any, record: any) => (
      <Button type="link" danger onClick={() => {
        Modal.confirm({
          title: '确认删除',
          content: '确定要删除这条承兑商汇率配置吗？',
          onOk: () => deleteMerchantMutation.mutate(record.id),
        });
      }}>删除</Button>
    )},
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>汇率配置</h1>

      {/* 自动汇率开关 */}
      <Card
        title={<span><ThunderboltOutlined /> 基础汇率来源</span>}
        style={{ marginBottom: 16 }}
        extra={
          autoSetting.enabled && (
            <Button
              icon={<SyncOutlined spin={fetchAutoMutation.isPending} />}
              onClick={() => fetchAutoMutation.mutate(autoSetting.platform)}
              loading={fetchAutoMutation.isPending}
              size="small"
            >
              立即拉取
            </Button>
          )
        }
      >
        <Row gutter={24} align="middle">
          <Col>
            <span style={{ marginRight: 8 }}>自动拉取汇率：</span>
            <Switch
              checked={autoSetting.enabled}
              onChange={(checked) => {
                autoSettingMutation.mutate({ enabled: checked, platform: autoSetting.platform || 'okx' });
              }}
              loading={autoSettingMutation.isPending}
              checkedChildren="开启"
              unCheckedChildren="关闭"
            />
          </Col>
          {autoSetting.enabled && (
            <Col>
              <span style={{ marginRight: 8 }}>数据源：</span>
              <Radio.Group
                value={autoSetting.platform || 'okx'}
                onChange={(e) => {
                  autoSettingMutation.mutate({ enabled: true, platform: e.target.value });
                }}
                optionType="button"
                buttonStyle="solid"
              >
                <Radio.Button value="okx">OKX (欧易)</Radio.Button>
                <Radio.Button value="binance">Binance (币安)</Radio.Button>
              </Radio.Group>
            </Col>
          )}
          <Col>
            {autoSetting.enabled ? (
              <Tag color="green" style={{ fontSize: 14, padding: '4px 12px' }}>
                自动模式 — {autoSetting.platform === 'binance' ? '币安' : 'OKX'}
                {autoSetting.last_rate && ` | 最新: ${autoSetting.last_rate}`}
              </Tag>
            ) : (
              <Tag color="orange" style={{ fontSize: 14, padding: '4px 12px' }}>手动模式 — 需手动设置基础汇率</Tag>
            )}
          </Col>
        </Row>
        {autoSetting.enabled && autoSetting.last_fetch_at && (
          <div style={{ marginTop: 8, color: '#999', fontSize: 12 }}>
            上次拉取时间: {autoSetting.last_fetch_at}
          </div>
        )}
        {autoSetting.enabled && (
          <Alert
            type="info"
            showIcon
            style={{ marginTop: 12 }}
            message="自动模式下，基础汇率将使用交易所实时价格。下方表单中的「基础汇率」字段仅在关闭自动拉取时生效。"
          />
        )}
      </Card>

      {/* 当前汇率展示 */}
      <Card title="当前生效汇率" extra={
        <Space>
          <Button icon={<ReloadOutlined />} onClick={() => refreshMutation.mutate()} loading={refreshMutation.isPending}>
            刷新缓存
          </Button>
          <Button icon={<HistoryOutlined />} onClick={() => setHistoryVisible(true)}>
            历史记录
          </Button>
        </Space>
      } style={{ marginBottom: 16 }}>
        <Row gutter={16} style={{ marginBottom: 16 }}>
          <Col span={4}>
            <Statistic
              title={<span>基础汇率 {autoSetting.enabled && <Tag color="blue" style={{ fontSize: 10 }}>自动</Tag>}</span>}
              value={rate?.base_rate || 0}
              precision={4}
            />
          </Col>
          <Col span={5}>
            <Statistic title="外汇买入汇率" value={buyRate} precision={4} valueStyle={{ color: '#cf1322' }} suffix={<span style={{ fontSize: 12 }}>({((rate?.buy_float_rate || 0) * 100).toFixed(2)}%)</span>} />
          </Col>
          <Col span={5}>
            <Statistic title="外汇卖出汇率" value={sellRate} precision={4} valueStyle={{ color: '#3f8600' }} suffix={<span style={{ fontSize: 12 }}>({((rate?.sell_float_rate || 0) * 100).toFixed(2)}%)</span>} />
          </Col>
          <Col span={5}>
            <Statistic title="C2C买入汇率" value={c2cBuyRate} precision={4} valueStyle={{ color: '#cf1322' }} suffix={<span style={{ fontSize: 12 }}>({((rate?.c2c_buy_float_rate ?? rate?.buy_float_rate ?? 0) * 100).toFixed(2)}%)</span>} />
          </Col>
          <Col span={5}>
            <Statistic title="C2C卖出汇率" value={c2cSellRate} precision={4} valueStyle={{ color: '#3f8600' }} suffix={<span style={{ fontSize: 12 }}>({((rate?.c2c_sell_float_rate ?? rate?.sell_float_rate ?? 0) * 100).toFixed(2)}%)</span>} />
          </Col>
        </Row>
      </Card>

      {/* 汇率配置表单 */}
      <Card title="汇率配置" style={{ marginBottom: 16 }}>
        <Form form={form} layout="vertical" onFinish={handleSave}>
          <Row gutter={16}>
            <Col span={8}>
              <Form.Item
                label={
                  <span>
                    基础汇率 (USDT/CNY)
                    {autoSetting.enabled && <Tag color="blue" style={{ marginLeft: 8, fontSize: 10 }}>自动拉取中，此项可留空</Tag>}
                  </span>
                }
                name="base_rate"
                rules={autoSetting.enabled ? [] : [{ required: true, message: '请输入基础汇率' }]}
                extra={autoSetting.enabled ? `当前自动汇率: ${autoSetting.last_rate || '拉取中...'}` : '关闭自动拉取时需手动设置'}
              >
                <InputNumber min={0} max={100} step={0.01} precision={4} style={{ width: '100%' }} placeholder={rate?.base_rate ? `当前: ${rate.base_rate}` : '如 7.2900'} />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item label="外汇平台 - 买入上浮 (%)" name="buy_float_rate" rules={[{ required: true }]}
                extra="会员通过外汇平台买U时的上浮比例"
              >
                <InputNumber min={0} max={100} step={0.1} precision={2} style={{ width: '100%' }} placeholder="如 3.95" />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item label="外汇平台 - 卖出下浮 (%)" name="sell_float_rate" rules={[{ required: true }]}
                extra="会员通过外汇平台卖U时的下浮比例"
              >
                <InputNumber min={0} max={100} step={0.1} precision={2} style={{ width: '100%' }} placeholder="如 1.46" />
              </Form.Item>
            </Col>
          </Row>
          <Row gutter={16}>
            <Col span={8}>
              <Form.Item label="C2C - 买入上浮 (%)" name="c2c_buy_float_rate" rules={[{ required: true }]}
                extra="平台自有会员买U时的上浮比例"
              >
                <InputNumber min={0} max={100} step={0.1} precision={2} style={{ width: '100%' }} placeholder="如 3.00" />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item label="C2C - 卖出下浮 (%)" name="c2c_sell_float_rate" rules={[{ required: true }]}
                extra="平台自有会员卖U时的下浮比例"
              >
                <InputNumber min={0} max={100} step={0.1} precision={2} style={{ width: '100%' }} placeholder="如 1.20" />
              </Form.Item>
            </Col>
            <Col span={8}>
              <Form.Item label="生效时间（可选）" name="effective_at">
                <DatePicker showTime style={{ width: '100%' }} placeholder="留空则立即生效" />
              </Form.Item>
            </Col>
          </Row>

          {/* 实时利润预览 */}
          {previewBaseRate > 0 && (
            <>
              <Divider orientation="left" style={{ color: '#cf1322', fontWeight: 600 }}>利润预览（红色标注）</Divider>
              <ProfitPreview baseRate={previewBaseRate} buyFloat={previewBuyFloat} sellFloat={previewSellFloat} label="外汇平台" />
              <ProfitPreview baseRate={previewBaseRate} buyFloat={previewC2cBuyFloat} sellFloat={previewC2cSellFloat} label="C2C 交易" />
            </>
          )}

          <Row gutter={16}>
            <Col span={8}>
              <Form.Item label=" ">
                <Button type="primary" htmlType="submit" loading={saveMutation.isPending}>
                  保存配置
                </Button>
              </Form.Item>
            </Col>
          </Row>
        </Form>
      </Card>

      {/* 承兑商专属汇率 */}
      <Card title="承兑商专属汇率" extra={
        <Button type="primary" icon={<PlusOutlined />} onClick={() => setMerchantModalVisible(true)}>
          新增
        </Button>
      }>
        <Table
          columns={merchantColumns}
          dataSource={merchantRatesData?.data?.list || []}
          rowKey="id"
          pagination={false}
        />
      </Card>

      {/* 历史记录弹窗 */}
      <Modal
        title="汇率配置历史"
        open={historyVisible}
        onCancel={() => setHistoryVisible(false)}
        footer={null}
        width={800}
      >
        <Table
          columns={historyColumns}
          dataSource={historyData?.data?.list || []}
          rowKey="id"
          pagination={false}
        />
      </Modal>

      {/* 承兑商汇率配置弹窗 */}
      <Modal
        title="配置承兑商专属汇率"
        open={merchantModalVisible}
        onCancel={() => {
          setMerchantModalVisible(false);
          merchantForm.resetFields();
        }}
        onOk={() => merchantForm.submit()}
        confirmLoading={saveMerchantMutation.isPending}
      >
        <Form form={merchantForm} layout="vertical" onFinish={handleSaveMerchant}>
          <Form.Item label="承兑商" name="merchant_id" rules={[{ required: true, message: '请选择承兑商' }]}>
            <Select
              placeholder="请选择承兑商"
              showSearch
              optionFilterProp="children"
              filterOption={(input, option) =>
                (option?.label ?? '').toLowerCase().includes(input.toLowerCase())
              }
              options={
                merchantListData?.data?.list?.map((merchant: any) => ({
                  value: merchant.id,
                  label: `${merchant.id} - ${merchant.user?.username || '未知'} (${merchant.user?.phone || ''})`,
                })) || []
              }
              loading={!merchantListData}
            />
          </Form.Item>
          <Form.Item label="付款方式" name="payment_method">
            <Select placeholder="留空表示所有付款方式" allowClear>
              <Select.Option value="alipay">支付宝</Select.Option>
              <Select.Option value="bank">银行卡</Select.Option>
              <Select.Option value="wechat">微信</Select.Option>
            </Select>
          </Form.Item>
          <Form.Item label="买入汇率" name="buy_rate">
            <InputNumber min={0} max={100} step={0.01} precision={4} style={{ width: '100%' }} placeholder="留空使用全局汇率" />
          </Form.Item>
          <Form.Item label="卖出汇率" name="sell_rate">
            <InputNumber min={0} max={100} step={0.01} precision={4} style={{ width: '100%' }} placeholder="留空使用全局汇率" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  );
}
