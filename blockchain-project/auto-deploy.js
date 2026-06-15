const { TronWeb } = require('tronweb');
const fs = require('fs');
const path = require('path');

// ==================== 配置 ====================
const PRIVATE_KEY = '73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E';
const FULL_NODE   = 'https://api.shasta.trongrid.io';

// Shasta 测试网 USDT
const USDT_ADDRESS           = 'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs';
// 四方分润地址
const PLATFORM_ADDRESS       = 'TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3';
const CHANNEL_ADDRESS        = 'TQx9g8phwC9d7oztbLv6pXtPTevaL9ZKn3';
const BUSINESS_ADDRESS       = 'TBYJSkjaGfdiqLNx2MPAdi5mHapsWBhtCw';
const FOREX_PLATFORM_ADDRESS = 'TNbaoFAE9FJJn79k8KuVarrRSmbgtReqyz';

async function deploy() {
    console.log('╔══════════════════════════════════════════════════╗');
    console.log('║  OXPAY Escrow — 自动部署到 Shasta 测试网         ║');
    console.log('╚══════════════════════════════════════════════════╝\n');

    const tronWeb = new TronWeb({
        fullHost: FULL_NODE,
        privateKey: PRIVATE_KEY,
        headers: { "TRON-PRO-API-KEY": '' }
    });
    tronWeb.setAddress(tronWeb.address.fromPrivateKey(PRIVATE_KEY));

    const deployer = tronWeb.address.fromPrivateKey(PRIVATE_KEY);
    console.log('部署地址:', deployer);

    // 用 REST API 查余额（更稳定）
    const https = require('https');
    function httpGet(url) {
        return new Promise((resolve, reject) => {
            https.get(url, { headers: { 'Accept': 'application/json' }, timeout: 15000 }, (res) => {
                let d = '';
                res.on('data', c => d += c);
                res.on('end', () => { try { resolve(JSON.parse(d)); } catch(e) { reject(e); } });
            }).on('error', reject);
        });
    }

    let balance = 0;
    try {
        const acc = await httpGet('https://api.shasta.trongrid.io/v1/accounts/' + deployer);
        if (acc.data && acc.data.length > 0) balance = acc.data[0].balance || 0;
    } catch(e) {
        console.log('查余额失败，继续尝试部署...');
        balance = 2000 * 1e6;
    }

    console.log('TRX 余额:', (balance / 1e6).toFixed(2), 'TRX\n');

    if (balance < 300 * 1e6) {
        console.error('❌ 余额不足！需要至少 300 TRX（当前 ' + (balance / 1e6) + ' TRX）');
        return;
    }

    // 读取编译产物
    const abiPath = path.join(__dirname, 'build', 'OXPAYEscrow.abi.json');
    const binPath = path.join(__dirname, 'build', 'OXPAYEscrow.bin');

    if (!fs.existsSync(abiPath) || !fs.existsSync(binPath)) {
        console.error('❌ 编译产物不存在，先运行: node compile-contract.js');
        return;
    }

    const abi = JSON.parse(fs.readFileSync(abiPath, 'utf8'));
    const bytecode = fs.readFileSync(binPath, 'utf8').trim();

    console.log('ABI 方法数:', abi.length);
    console.log('Bytecode 大小:', (bytecode.length / 2), 'bytes\n');
    console.log('正在部署合约...\n');

    try {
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
        }, deployer);

        const signedTx = await tronWeb.trx.sign(tx, PRIVATE_KEY);
        const receipt = await tronWeb.trx.sendRawTransaction(signedTx);

        if (receipt.result) {
            console.log('⏳ 交易已提交，等待确认...');
            console.log('交易哈希:', receipt.txid);

            // 轮询等待确认
            let contractAddress = '';
            for (let w = 0; w < 12; w++) {
                await new Promise(r => setTimeout(r, 5000));
                try {
                    const info = await httpGet('https://api.shasta.trongrid.io/v1/transactions/' + receipt.txid + '/info');
                    if (info && info.contract_address) {
                        contractAddress = tronWeb.address.fromHex(info.contract_address);
                        break;
                    }
                } catch(e) {}
                // fallback: try wallet API
                try {
                    const txInfo = await tronWeb.trx.getTransactionInfo(receipt.txid);
                    if (txInfo && txInfo.contract_address) {
                        contractAddress = tronWeb.address.fromHex(txInfo.contract_address);
                        break;
                    }
                } catch(e) {}
                console.log('  等待确认... (' + (w+1)*5 + 's)');
            }

            if (!contractAddress) {
                console.log('\n交易已提交但确认超时，请手动查看：');
                console.log('https://shasta.tronscan.org/#/transaction/' + receipt.txid);
                return;
            }

            console.log('\n╔══════════════════════════════════════════════════╗');
            console.log('║  ✅  合约部署成功！                               ║');
            console.log('╚══════════════════════════════════════════════════╝\n');
            console.log('合约地址:  ', contractAddress);
            console.log('交易哈希:  ', receipt.txid);
            console.log('浏览器查看:', 'https://shasta.tronscan.org/#/contract/' + contractAddress);

            console.log('\n════════════════════════════════════════');
            console.log('  请更新 .env.docker：');
            console.log('════════════════════════════════════════');
            console.log('TRON_ESCROW_ADDRESS=' + contractAddress);
            console.log('TRON_PLATFORM_ADDRESS=' + deployer);
            console.log('TRON_PLATFORM_PRIVATE_KEY=' + PRIVATE_KEY);
            console.log('════════════════════════════════════════\n');
        } else {
            console.error('❌ 交易失败:', JSON.stringify(receipt));
        }
    } catch (e) {
        console.error('❌ 部署失败:', e.message || e);
    }
}

deploy();
