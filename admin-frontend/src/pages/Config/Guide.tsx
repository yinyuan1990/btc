import React from 'react';
import { Card, Tabs, Typography, Descriptions, Alert, Divider } from 'antd';
import {
  SafetyCertificateOutlined,
  DollarOutlined,
  SwapOutlined,
  FileTextOutlined,
  PieChartOutlined,
  HistoryOutlined,
} from '@ant-design/icons';

const { Title, Paragraph, Text } = Typography;

const tabItems = [
  {
    key: 'deposit',
    label: (
      <span><SafetyCertificateOutlined /> 保证金配置</span>
    ),
    children: (
      <Typography>
        <Title level={4}>保证金配置说明</Title>
        <Paragraph>控制承兑商保证金的缴纳、冻结、退还等规则，确保交易安全。</Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="最低保证金">
            承兑商必须缴纳的最低保证金金额（USDT），低于此金额无法开启接单。
          </Descriptions.Item>
          <Descriptions.Item label="冻结比例">
            每笔订单锁定的保证金比例。例如设置100%，则接一笔100U的单就冻结100U保证金。
          </Descriptions.Item>
          <Descriptions.Item label="最低冻结金额">
            每笔订单最少冻结的保证金金额，防止小额订单不冻结保证金。
          </Descriptions.Item>
          <Descriptions.Item label="退还天数">
            承兑商申请退还保证金后，审核通过的等待天数。
          </Descriptions.Item>
          <Descriptions.Item label="退还手续费">
            退还保证金时收取的手续费比例或固定费用。
          </Descriptions.Item>
          <Descriptions.Item label="是否限制接单">
            开启后，保证金不足的承兑商无法接新订单。
          </Descriptions.Item>
        </Descriptions>
        <Alert
          style={{ marginTop: 16 }}
          type="info"
          message="使用建议"
          description="初期可设较低保证金吸引承兑商入驻，运营稳定后逐步提高以保障交易安全。建议冻结比例设为100%。"
        />
      </Typography>
    ),
  },
  {
    key: 'rate',
    label: (
      <span><DollarOutlined /> 汇率配置</span>
    ),
    children: (
      <Typography>
        <Title level={4}>汇率配置说明</Title>
        <Paragraph>管理USDT与CNY(¥)之间的兑换汇率，控制买卖价差（利润来源）。</Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="基础汇率（实时汇率）">
            系统从OKX获取的USDT/CNY实时汇率，作为利润计算的基准。
          </Descriptions.Item>
          <Descriptions.Item label="外汇平台 - 买入上浮(%)">
            会员买U时，在实时汇率基础上加价的百分比。例如实时6.84，上浮3.95%，会员看到的买入价≈7.11。
          </Descriptions.Item>
          <Descriptions.Item label="外汇平台 - 卖出下浮(%)">
            会员卖U时，在实时汇率基础上降价的百分比。例如实时6.84，下浮1.46%，会员看到的卖出价≈6.74。
          </Descriptions.Item>
          <Descriptions.Item label="C2C - 买入上浮(%)">
            C2C模式下会员买U的上浮比例，可与外汇平台不同。
          </Descriptions.Item>
          <Descriptions.Item label="C2C - 卖出下浮(%)">
            C2C模式下会员卖U的下浮比例。
          </Descriptions.Item>
          <Descriptions.Item label="承兑商专属汇率">
            可为单个承兑商设置独立的上下浮比例，覆盖全局设置。
          </Descriptions.Item>
        </Descriptions>
        <Alert
          style={{ marginTop: 16 }}
          type="warning"
          message="核心利润来源"
          description="买卖价差 = 系统利润。买入上浮越高、卖出下浮越大，利润越多，但会员看到的价格竞争力会下降。需平衡利润与用户体验。"
        />
      </Typography>
    ),
  },
  {
    key: 'order',
    label: (
      <span><FileTextOutlined /> 订单配置</span>
    ),
    children: (
      <Typography>
        <Title level={4}>订单配置说明</Title>
        <Paragraph>控制订单的金额范围、超时规则等。</Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="最小交易金额(USDT)">
            每笔订单的最低USDT交易金额，防止过小交易导致手续费占比过高。
          </Descriptions.Item>
          <Descriptions.Item label="最大交易金额(USDT)">
            每笔订单的最高USDT交易金额，控制单笔风险。
          </Descriptions.Item>
          <Descriptions.Item label="付款超时(分钟)">
            买家下单后必须在此时间内完成付款并点击"已付款"，超时订单自动取消。
          </Descriptions.Item>
          <Descriptions.Item label="自动取消超时(分钟)">
            锁定状态的订单超过此时间未付款，系统自动强制取消并释放冻结的保证金给承兑商。
          </Descriptions.Item>
        </Descriptions>
        <Alert
          style={{ marginTop: 16 }}
          type="info"
          message="使用建议"
          description="付款超时建议15-30分钟，自动取消超时建议1-5分钟（短于付款超时）。金额范围根据实际业务需求设置。"
        />
      </Typography>
    ),
  },
  {
    key: 'profit',
    label: (
      <span><SwapOutlined /> 分润配置</span>
    ),
    children: (
      <Typography>
        <Title level={4}>分润配置说明（链上分润）</Title>
        <Paragraph>配置链上转账时的自动分润地址和比例。</Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="分润地址">
            接收链上分润的TRON钱包地址列表。
          </Descriptions.Item>
          <Descriptions.Item label="分润比例">
            每个地址对应的分润百分比。
          </Descriptions.Item>
          <Descriptions.Item label="分润记录">
            查看历史分润记录和统计数据。
          </Descriptions.Item>
        </Descriptions>
        <Alert
          style={{ marginTop: 16 }}
          type="info"
          message="说明"
          description="此配置用于链上USDT转账时的自动分润（如平台收款地址、运营地址等），与下方的'利润分配'（价差利润的四方分成）是两个独立的功能。"
        />
      </Typography>
    ),
  },
  {
    key: 'profit-share',
    label: (
      <span><PieChartOutlined /> 利润分配</span>
    ),
    children: (
      <Typography>
        <Title level={4}>利润分配说明（价差利润四方分成）</Title>
        <Paragraph>配置每笔订单产生的价差利润如何分配给各方。</Paragraph>

        <Divider orientation="left">买U利润分配</Divider>
        <Paragraph>
          <Text strong>利润来源：</Text>会员付款法币 &divide; 实时汇率 &minus; 购买USDT数量 = 价差利润
        </Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="承兑商比例(%)">
            承兑商获得的利润占比，直接增加其保证金余额。
          </Descriptions.Item>
          <Descriptions.Item label="总代理比例(%)">
            总代理的利润占比。由OXPay私下结佣，系统内不自动转账，该部分归入平台利润。
          </Descriptions.Item>
          <Descriptions.Item label="上级代理比例(%)">
            承兑商的上级代理（须为承兑商）的分润占比。若无上级代理则归平台。仅一级。
          </Descriptions.Item>
          <Descriptions.Item label="平台比例(%)">
            平台获取的利润占比。
          </Descriptions.Item>
        </Descriptions>

        <Divider orientation="left">卖U利润分配</Divider>
        <Paragraph>
          <Text strong>利润来源：</Text>锁定USDT数量 &minus; 承兑商付款法币 &divide; 实时汇率 = 价差利润
        </Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="承兑商比例(%)">
            承兑商获得的利润占比。
          </Descriptions.Item>
          <Descriptions.Item label="平台比例(%)">
            平台获得的利润占比。卖U仅有承兑商和平台两方分。
          </Descriptions.Item>
        </Descriptions>

        <Alert
          style={{ marginTop: 16 }}
          type="warning"
          message="重要规则"
          description={
            <ul style={{ margin: 0, paddingLeft: 20 }}>
              <li>买U四方比例之和必须 = 100%</li>
              <li>卖U两方比例之和必须 = 100%</li>
              <li>利润分配日志记录在服务器 lr.txt 文件中，可随时查验</li>
              <li>承兑商的利润直接加到保证金余额，同时记录资产流水</li>
            </ul>
          }
        />

        <Divider orientation="left">举例说明</Divider>
        <Card size="small" style={{ marginBottom: 8 }}>
          <Paragraph style={{ margin: 0 }}>
            <Text strong>买U示例：</Text>会员买100U，实时汇率6.84，上浮3.95%，显示价7.11 &rarr; 付711CNY<br />
            利润 = 711 &divide; 6.84 &minus; 100 = 3.9473U<br />
            承兑商50% = 1.9737U | 总代理4.5% = 0.1776U(归平台) | 上级代理3% = 0.1184U | 平台42.5% = 1.6776U
          </Paragraph>
        </Card>
        <Card size="small">
          <Paragraph style={{ margin: 0 }}>
            <Text strong>卖U示例：</Text>会员卖100U，实时汇率6.84，下浮1.46%，结算价6.74 &rarr; 承兑商付674CNY<br />
            利润 = 100 &minus; 674 &divide; 6.84 = 1.462U<br />
            承兑商30% = 0.4386U | 平台70% = 1.0234U
          </Paragraph>
        </Card>
      </Typography>
    ),
  },
  {
    key: 'history',
    label: (
      <span><HistoryOutlined /> 配置历史</span>
    ),
    children: (
      <Typography>
        <Title level={4}>配置历史说明</Title>
        <Paragraph>记录所有配置变更的审计日志，支持回滚。</Paragraph>
        <Descriptions bordered column={1} size="small">
          <Descriptions.Item label="配置类型筛选">
            可按配置类型（保证金、汇率、订单、分润、手续费）筛选变更记录。
          </Descriptions.Item>
          <Descriptions.Item label="变更内容">
            显示每次修改的具体字段和值的变化。
          </Descriptions.Item>
          <Descriptions.Item label="回滚操作">
            支持将某项配置回滚到历史版本，操作后会生成新的变更记录。
          </Descriptions.Item>
          <Descriptions.Item label="操作人和时间">
            记录每次修改的管理员和操作时间，便于追溯。
          </Descriptions.Item>
        </Descriptions>
        <Alert
          style={{ marginTop: 16 }}
          type="info"
          message="使用建议"
          description="修改重要配置（如汇率、利润分配比例）前，建议先查看当前生效的配置和历史记录。回滚操作不可撤销，请谨慎使用。"
        />
      </Typography>
    ),
  },
];

const ConfigGuide: React.FC = () => {
  return (
    <div>
      <Card title="系统配置说明" style={{ marginBottom: 16 }}>
        <Alert
          type="info"
          message="本页汇总说明后台所有系统配置项的作用和使用方法，请切换Tab查看各配置的详细说明。"
          style={{ marginBottom: 16 }}
        />
        <Tabs
          defaultActiveKey="deposit"
          items={tabItems}
          tabPosition="left"
          style={{ minHeight: 500 }}
        />
      </Card>
    </div>
  );
};

export default ConfigGuide;
