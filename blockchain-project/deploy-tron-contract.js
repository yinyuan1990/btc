const TronWeb = require('tronweb');
const fs = require('fs');
const path = require('path');

// ==================== 配置区 ====================
// 部署者私钥（测试网）— 需要有 TRX 余额用于支付部署 Gas
const PRIVATE_KEY = '73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E';

// 网络
const FULL_NODE   = 'https://api.shasta.trongrid.io';
const SOLIDITY_NODE = 'https://api.shasta.trongrid.io';
const EVENT_SERVER  = 'https://api.shasta.trongrid.io';

// Shasta 测试网 USDT 地址
const USDT_ADDRESS = 'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs';

// 四方分润地址
const PLATFORM_ADDRESS      = 'TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3'; // OXPAY 平台（同部署者）
const CHANNEL_ADDRESS        = 'TQx9g8phwC9d7oztbLv6pXtPTevaL9ZKn3'; // 渠道/代理
const BUSINESS_ADDRESS       = 'TBYJSkjaGfdiqLNx2MPAdi5mHapsWBhtCw'; // 商务合作方
const FOREX_PLATFORM_ADDRESS = 'TNbaoFAE9FJJn79k8KuVarrRSmbgtReqyz'; // 外汇平台

// ==================== 部署逻辑 ====================

async function main() {
    console.log('╔══════════════════════════════════════════════╗');
    console.log('║   OXPAY Escrow — TRON Shasta 测试网部署     ║');
    console.log('╚══════════════════════════════════════════════╝\n');

    const tronWeb = new TronWeb({
        fullHost: FULL_NODE,
        privateKey: PRIVATE_KEY
    });

    const deployer = tronWeb.address.fromPrivateKey(PRIVATE_KEY);
    console.log('部署地址:', deployer);

    const balance = await tronWeb.trx.getBalance(deployer);
    console.log('TRX 余额:', (balance / 1e6).toFixed(2), 'TRX\n');

    if (balance < 500 * 1e6) {
        console.error('❌  余额不足！部署合约需要至少 500 TRX');
        console.log('请到 Shasta 水龙头领取测试 TRX:');
        console.log('  https://shasta.tronscan.org/#/tools/trc20-token-faucet');
        console.log('  或 https://www.trongrid.io/faucet\n');
        return;
    }

    // 读取合约源代码
    const contractPath = path.join(__dirname, '..', 'OXPAYEscrow.sol');
    if (!fs.existsSync(contractPath)) {
        console.error('❌  合约文件不存在:', contractPath);
        return;
    }
    const source = fs.readFileSync(contractPath, 'utf8');
    console.log('合约文件:', contractPath);
    console.log('合约大小:', source.length, '字节\n');

    console.log('────────────────────────────────────────');
    console.log('⚠  TronWeb 不内置 Solidity 编译器');
    console.log('   需要先获取 ABI + Bytecode，有以下方式：');
    console.log('────────────────────────────────────────\n');

    console.log('【推荐】方式一：TronIDE 在线部署');
    console.log('  1. 打开 https://www.tronide.io/');
    console.log('  2. 新建文件 OXPAYEscrow.sol，粘贴合约代码');
    console.log('  3. 编译器版本选 0.8.x（勾选 Enable optimization, runs=200）');
    console.log('  4. 点击 Compile');
    console.log('  5. 切到 Deploy & Run → Environment 选 Injected TronLink');
    console.log('  6. 连接 TronLink（切到 Shasta 测试网）');
    console.log('  7. 构造参数填入以下 5 个地址：');
    console.log(`     _usdtAddress:         ${USDT_ADDRESS}`);
    console.log(`     _platformAddr:        ${PLATFORM_ADDRESS}`);
    console.log(`     _channelAddr:         ${CHANNEL_ADDRESS}`);
    console.log(`     _businessAddr:        ${BUSINESS_ADDRESS}`);
    console.log(`     _forexPlatformAddr:   ${FOREX_PLATFORM_ADDRESS}`);
    console.log('  8. 点击 Deploy，TronLink 弹窗确认');
    console.log('  9. 部署成功后复制合约地址\n');

    console.log('方式二：solcjs 本地编译 + 脚本部署');
    console.log('  npm install -g solc');
    console.log('  solcjs --abi --bin --optimize OXPAYEscrow.sol');
    console.log('  然后运行 node deploy-tron-compiled.js <abi.json> <bin>\n');

    console.log('方式三：TronBox 工程化');
    console.log('  npm install -g tronbox');
    console.log('  tronbox init');
    console.log('  cp ../OXPAYEscrow.sol contracts/');
    console.log('  配置 tronbox.js → shasta 网络');
    console.log('  tronbox compile');
    console.log('  tronbox migrate --network shasta\n');

    console.log('════════════════════════════════════════════');
    console.log('  部署后请将合约地址更新到以下位置：');
    console.log('════════════════════════════════════════════');
    console.log('  .env.docker → TRON_ESCROW_ADDRESS=<合约地址>');
    console.log('  .env.docker → TRON_PLATFORM_ADDRESS=' + deployer);
    console.log('  .env.docker → TRON_PLATFORM_PRIVATE_KEY=' + PRIVATE_KEY);
    console.log('════════════════════════════════════════════\n');
}

// ==================== 辅助：如果已有编译产物，直接部署 ====================

async function deployCompiled(abiPath, bytecodePath) {
    if (!fs.existsSync(abiPath) || !fs.existsSync(bytecodePath)) {
        console.error('❌  请提供 ABI 和 Bytecode 文件路径');
        return;
    }

    const abi = JSON.parse(fs.readFileSync(abiPath, 'utf8'));
    const bytecode = fs.readFileSync(bytecodePath, 'utf8').trim();

    const tronWeb = new TronWeb({
        fullHost: FULL_NODE,
        privateKey: PRIVATE_KEY
    });

    console.log('正在部署合约...');

    const tx = await tronWeb.transactionBuilder.createSmartContract({
        abi: abi,
        bytecode: bytecode,
        feeLimit: 1500000000,
        callValue: 0,
        userFeePercentage: 100,
        originEnergyLimit: 10000000,
        parameters: [
            USDT_ADDRESS,
            PLATFORM_ADDRESS,
            CHANNEL_ADDRESS,
            BUSINESS_ADDRESS,
            FOREX_PLATFORM_ADDRESS
        ]
    }, tronWeb.address.fromPrivateKey(PRIVATE_KEY));

    const signedTx = await tronWeb.trx.sign(tx, PRIVATE_KEY);
    const receipt = await tronWeb.trx.sendRawTransaction(signedTx);

    if (receipt.result) {
        const contractAddress = tronWeb.address.fromHex(
            '41' + receipt.transaction.contract_address
        );
        console.log('\n✅  合约部署成功！');
        console.log('合约地址:', contractAddress);
        console.log('交易哈希:', receipt.txid);
        console.log('\n更新 .env.docker:');
        console.log(`  TRON_ESCROW_ADDRESS=${contractAddress}`);
    } else {
        console.error('❌  部署失败:', receipt);
    }
}

// 入口
const args = process.argv.slice(2);
if (args.length === 2) {
    deployCompiled(args[0], args[1]);
} else {
    main();
}
